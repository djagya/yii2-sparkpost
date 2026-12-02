<?php

namespace djagya\sparkpost\tests;

use djagya\sparkpost\ApiException;
use djagya\sparkpost\HttpClient;
use djagya\sparkpost\Mailer;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\base\DynamicModel;
use yii\base\InvalidConfigException;
use yii\httpclient\Client;
use yii\httpclient\CurlTransport;
use yii\httpclient\Exception as HttpClientException;

class MailerTest extends TestCase
{
    private const OK = [200, '{"results":{"total_accepted_recipients":1,"total_rejected_recipients":0,"id":"transaction-id"}}'];
    private const SERVER_ERROR = [503, '{"errors":[{"message":"Service unavailable"}]}'];
    private const UNAUTHORIZED = [401, '{"errors":[{"message":"Unauthorized."}]}'];
    private const RATE_LIMITED = [429, '{"errors":[{"message":"Too many requests"}]}'];

    protected function setUp(): void
    {
        new \yii\console\Application(['id' => 'app', 'basePath' => __DIR__]);
    }

    /**
     * Builds a mailer whose requests are answered by a FakeTransport; retries don't wait (the waits are recorded).
     */
    private function mailer(array $answers, array $config = []): RecordingMailer
    {
        return new RecordingMailer($config + [
            'apiKey' => 'key',
            'useDefaultEmail' => false,
            'retryDelay' => 0,
            'httpClient' => new Client(['transport' => new FakeTransport(['answers' => $answers])]),
        ]);
    }

    private function send(Mailer $mailer): bool
    {
        return $mailer->compose()->setTo('mail@example.com')->send();
    }

    private function transport(Mailer $mailer): FakeTransport
    {
        return $mailer->httpClient->getTransport();
    }

    public function testApiKeyRequired()
    {
        $this->expectException(InvalidConfigException::class);
        new Mailer(['useDefaultEmail' => false]);
    }

    public function testApiKeyIsString()
    {
        $this->expectException(InvalidConfigException::class);
        new Mailer(['apiKey' => [], 'useDefaultEmail' => false]);
    }

    public function testDefaultEmailAdminEmailRequired()
    {
        $this->expectException(InvalidConfigException::class);
        new Mailer(['apiKey' => 'key']);
    }

    public function testNoDefaultEmail()
    {
        $mailer = new Mailer(['apiKey' => 'key', 'useDefaultEmail' => false]);

        $this->assertEmpty($mailer->defaultEmail);
        $this->assertEmpty($mailer->compose()->getReplyTo());
    }

    public function testDefaultEmail()
    {
        Yii::$app->params['adminEmail'] = 'test@mail.com';

        $mailer = new Mailer(['apiKey' => 'key']);

        $email = Yii::$app->name . '<' . Yii::$app->params['adminEmail'] . '>';

        $this->assertEquals($email, $mailer->defaultEmail);
        $message = $mailer->compose();
        $this->assertEquals($email, $message->getReplyTo());
        $this->assertEquals($email, $message->getFrom());
    }

    public function testSandboxInheritance()
    {
        $mailer = new Mailer(['apiKey' => 'key', 'useDefaultEmail' => false, 'sandbox' => true]);

        $this->assertTrue($mailer->sandbox);
        $this->assertTrue($mailer->compose()->getSandbox());
    }

    public function testDefaultHttpClientIsCurl()
    {
        $mailer = new Mailer(['apiKey' => 'key', 'useDefaultEmail' => false]);

        $this->assertInstanceOf(CurlTransport::class, $mailer->httpClient->getTransport());
    }

    public function testSuccessSend()
    {
        $mailer = $this->mailer([self::OK], ['sandbox' => true, 'timeout' => 7]);

        $this->assertTrue($this->send($mailer));
        $this->assertEquals(1, $mailer->sentCount);
        $this->assertEquals(0, $mailer->rejectedCount);
        $this->assertEquals('transaction-id', $mailer->lastTransmissionId);

        // One JSON POST to the transmissions endpoint, authorized by the key.
        $requests = $this->transport($mailer)->requests;
        $this->assertCount(1, $requests);
        $this->assertSame('post', strtolower($requests[0]->getMethod()));
        $this->assertSame('https://api.sparkpost.com/api/v1/transmissions', $requests[0]->getFullUrl());
        $this->assertSame('key', $requests[0]->getHeaders()->get('Authorization'));
        $this->assertStringContainsString('application/json', $requests[0]->getHeaders()->get('Content-Type'));
        $this->assertSame(['timeout' => 7], $requests[0]->getOptions());
        $body = json_decode($requests[0]->getContent(), true);
        $this->assertSame([['address' => ['email' => 'mail@example.com']]], $body['recipients']);
        $this->assertTrue($body['options']['sandbox']);
    }

    public function testEuApiUrl()
    {
        $mailer = $this->mailer([self::OK], ['apiUrl' => 'https://api.eu.sparkpost.com/api/v1/']);

        $this->assertTrue($this->send($mailer));
        $this->assertSame(
            'https://api.eu.sparkpost.com/api/v1/transmissions',
            $this->transport($mailer)->requests[0]->getFullUrl()
        );
    }

    public function testRejectedSend()
    {
        $mailer = $this->mailer([[200, '{"results":{"total_accepted_recipients":1,"total_rejected_recipients":1,"id":"transaction-id"}}']]);

        $this->assertTrue($this->send($mailer));
        $this->assertEquals(1, $mailer->sentCount);
        $this->assertEquals(1, $mailer->rejectedCount);
        $this->assertEquals('transaction-id', $mailer->lastTransmissionId);
    }

    public function testAllRejectedSend()
    {
        $mailer = $this->mailer([[200, '{"results":{"total_accepted_recipients":0,"total_rejected_recipients":1,"id":"transaction-id"}}']]);

        $this->assertFalse($this->send($mailer));
        $this->assertEquals(0, $mailer->sentCount);
        $this->assertEquals(1, $mailer->rejectedCount);
        $this->assertEquals('transaction-id', $mailer->lastTransmissionId);
    }

    /**
     * We shouldn't get any exceptions here in non-development mode, and no request is made.
     */
    public function testEmptySend()
    {
        $mailer = $this->mailer([]);

        $this->assertFalse(
            $mailer->compose()
                ->setTextBody('test message')
                ->setSubject('test')
                ->setFrom('test@sparkpostbox.com')
                ->setTo([])
                ->send()
        );
        $this->assertCount(0, $this->transport($mailer)->requests);
    }

    public function testClientErrorIsNotRetried()
    {
        $mailer = $this->mailer([self::UNAUTHORIZED, self::OK], ['developmentMode' => false]);

        $this->assertFalse($this->send($mailer));
        $this->assertCount(1, $this->transport($mailer)->requests);
        $this->assertInstanceOf(ApiException::class, $mailer->lastError);
        $this->assertSame(401, $mailer->lastError->getStatusCode());
        $this->assertSame(self::UNAUTHORIZED[1], $mailer->lastError->getBody());
    }

    public function testDevelopmentModeThrowsApiException()
    {
        $mailer = $this->mailer([self::UNAUTHORIZED], ['developmentMode' => true]);

        try {
            $this->send($mailer);
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertSame(401, $e->getStatusCode());
            $this->assertSame(self::UNAUTHORIZED[1], $e->getBody());
            $this->assertSame($e, $mailer->lastError);
        }
    }

    public function testServerErrorIsRetriedUntilSuccess()
    {
        $mailer = $this->mailer([self::SERVER_ERROR, self::SERVER_ERROR, self::OK]);

        $this->assertTrue($this->send($mailer));
        $this->assertCount(3, $this->transport($mailer)->requests);
        $this->assertNull($mailer->lastError);
        $this->assertEquals('transaction-id', $mailer->lastTransmissionId);
    }

    public function testRetryLimit()
    {
        $mailer = $this->mailer(
            array_fill(0, 10, self::SERVER_ERROR),
            ['developmentMode' => false, 'retryLimit' => 3]
        );

        $this->assertFalse($this->send($mailer));
        $this->assertCount(4, $this->transport($mailer)->requests); // the first try and 3 retries
        $this->assertSame(503, $mailer->lastError->getStatusCode());
    }

    public function testNoRetries()
    {
        $mailer = $this->mailer(array_fill(0, 3, self::SERVER_ERROR), ['developmentMode' => false, 'retryLimit' => 0]);

        $this->assertFalse($this->send($mailer));
        $this->assertCount(1, $this->transport($mailer)->requests);
    }

    public function testRateLimitIsRetried()
    {
        $mailer = $this->mailer([self::RATE_LIMITED, self::OK]);

        $this->assertTrue($this->send($mailer));
        $this->assertCount(2, $this->transport($mailer)->requests);
    }

    public function testConnectErrorIsRetried()
    {
        foreach ([6, 7] as $errno) {
            $mailer = $this->mailer([new HttpClientException("Curl error: #$errno", $errno), self::OK]);

            $this->assertTrue($this->send($mailer), "curl error $errno");
            $this->assertCount(2, $this->transport($mailer)->requests);
        }
    }

    /**
     * After a timeout (28) or a cut answer (52, 56) the mail may already be sent, so it is not sent again.
     */
    public function testErrorsAfterTheRequestWentOutAreNotRetried()
    {
        foreach ([28, 52, 56] as $errno) {
            $mailer = $this->mailer(
                [new HttpClientException("Curl error: #$errno", $errno), self::OK],
                ['developmentMode' => false]
            );

            $this->assertFalse($this->send($mailer), "curl error $errno");
            $this->assertCount(1, $this->transport($mailer)->requests);
            $this->assertSame(0, $mailer->lastError->getStatusCode());
        }
    }

    public function testRetryDelayDoublesAndIsCapped()
    {
        $mailer = $this->mailer(
            array_fill(0, 7, self::SERVER_ERROR),
            ['developmentMode' => false, 'retryLimit' => 6, 'retryDelay' => 1]
        );

        $this->assertFalse($this->send($mailer));
        $this->assertSame([1, 2, 4, 5, 5, 5], $mailer->waits);
    }

    public function testRetryAfterOf429IsWaitedForAndCapped()
    {
        $limited = function ($seconds) {
            return [429, '{}', ["Retry-After: $seconds"]];
        };
        $mailer = $this->mailer(
            [$limited(3), $limited(30), $limited('Wed, 21 Oct 2026 07:28:00 GMT'), self::RATE_LIMITED, self::OK],
            ['retryLimit' => 4, 'retryDelay' => 1]
        );

        $this->assertTrue($this->send($mailer));
        // 3 s as asked, 30 s capped at 5, then the backoff step (4 s, 8 s capped) when the header is not a number
        $this->assertSame([3, 5, 4, 5], $mailer->waits);
    }

    public function testNetworkErrorSurfacesAsApiException()
    {
        $error = new HttpClientException('Curl error: #7 - connect', 7);
        $mailer = $this->mailer(array_fill(0, 2, $error), ['retryLimit' => 1]);

        try {
            $this->send($mailer);
            $this->fail('ApiException expected');
        } catch (ApiException $e) {
            $this->assertSame(0, $e->getStatusCode());
            $this->assertSame($error, $e->getPrevious());
            $this->assertCount(2, $this->transport($mailer)->requests);
        }
    }

    /**
     * yii2-httpclient's JSON formatter calls toArray() on objects, which would put a user record
     * (password hash, tokens) given as a view param into substitution_data.
     */
    public function testArrayableViewParamIsNotExpanded()
    {
        $mailer = $this->mailer([self::OK]);
        $user = new DynamicModel(['password_hash' => 'SECRET-HASH', 'auth_key' => 'SECRET-KEY']);

        $this->assertTrue($mailer->compose(null, ['user' => $user, 'name' => 'Ann'])->setTo('mail@example.com')->send());

        $content = $this->transport($mailer)->requests[0]->getContent();
        $this->assertStringNotContainsString('SECRET', $content);
        $this->assertSame(['user' => [], 'name' => 'Ann'], json_decode($content, true)['substitution_data']);
    }

    public function testInvalidUtf8IsAnApiExceptionWithoutRequest()
    {
        $mailer = $this->mailer([self::OK], ['developmentMode' => false]);

        $this->assertFalse($mailer->compose()->setTo('mail@example.com')->setSubject("Caf\xE9")->send());
        $this->assertCount(0, $this->transport($mailer)->requests);
        $this->assertSame(0, $mailer->lastError->getStatusCode());
        $this->assertStringContainsString('JSON', $mailer->lastError->getMessage());

        $mailer = $this->mailer([self::OK], ['developmentMode' => true]);
        $this->expectException(ApiException::class);
        $mailer->compose()->setTo('mail@example.com')->setSubject("Caf\xE9")->send();
    }

    public function testSuccessWithoutJsonBodyIsSent()
    {
        $mailer = $this->mailer([[200, 'OK']]);
        Yii::getLogger()->messages = [];

        $this->assertTrue($this->send($mailer));
        $this->assertNull($mailer->lastError);
        $warnings = array_filter(Yii::getLogger()->messages, function ($m) {
            return $m[1] === \yii\log\Logger::LEVEL_WARNING && $m[2] === Mailer::LOG_CATEGORY;
        });
        $this->assertCount(1, $warnings);
    }

    public function testSuccessWithoutJsonBodyCountsTheRecipients()
    {
        $mailer = $this->mailer([[200, 'OK']]);

        $mailer->compose()->setTo(['a@example.com', 'b@example.com'])->setCc('c@example.com')->send();
        $this->assertSame(3, $mailer->sentCount);
    }

    public function testSuccessWithoutResultsIsSentLikeNonJson()
    {
        $mailer = $this->mailer([[200, '{}']]);
        Yii::getLogger()->messages = [];

        $this->assertTrue($mailer->compose()->setTo(['a@example.com', 'b@example.com'])->send());
        $this->assertSame(2, $mailer->sentCount);
        $this->assertNull($mailer->lastError);
        $warnings = array_filter(Yii::getLogger()->messages, function ($m) {
            return $m[1] === \yii\log\Logger::LEVEL_WARNING && $m[2] === Mailer::LOG_CATEGORY;
        });
        $this->assertCount(1, $warnings);
    }

    public function testHttpClientGivenAsClassNameGetsTheCurlTransport()
    {
        $mailer = new Mailer(['apiKey' => 'key', 'useDefaultEmail' => false, 'httpClient' => HttpClient::class]);

        $this->assertInstanceOf(HttpClient::class, $mailer->httpClient);
        $this->assertInstanceOf(CurlTransport::class, $mailer->httpClient->getTransport());
    }

    public function testPartialHttpClientConfigKeepsTheDefaults()
    {
        $mailer = new Mailer([
            'apiKey' => 'key',
            'useDefaultEmail' => false,
            'httpClient' => ['requestConfig' => ['options' => ['proxy' => 'tcp://127.0.0.1:3128']]],
        ]);

        $this->assertInstanceOf(HttpClient::class, $mailer->httpClient);
        $this->assertInstanceOf(CurlTransport::class, $mailer->httpClient->getTransport());
        $this->assertSame(['options' => ['proxy' => 'tcp://127.0.0.1:3128']], $mailer->httpClient->requestConfig);
    }

    public function testHttpClientGivenAsObjectStaysAsGiven()
    {
        $client = new Client();
        $mailer = new Mailer(['apiKey' => 'key', 'useDefaultEmail' => false, 'httpClient' => $client]);

        $this->assertSame($client, $mailer->httpClient);
    }

    public function testLogTokenHoldsNeitherTheKeyNorTheBody()
    {
        $token = (new HttpClient())->createRequestLogToken(
            'post',
            'https://api.sparkpost.com/api/v1/transmissions',
            ['Authorization: SECRET-KEY', 'Content-Type: application/json'],
            '{"recipients":[{"address":{"email":"secret@example.com"}}]}'
        );

        $this->assertStringContainsString('POST https://api.sparkpost.com/api/v1/transmissions', $token);
        $this->assertStringNotContainsString('SECRET-KEY', $token);
        $this->assertStringNotContainsString('secret@example.com', $token);
    }

    /**
     * Sends through the real CurlTransport to a closed local port (no network), then reads the Yii log.
     */
    public function testApiKeyIsNotLoggedByASend()
    {
        $mailer = new Mailer([
            'apiKey' => 'SECRET-KEY',
            'useDefaultEmail' => false,
            'apiUrl' => 'http://127.0.0.1:9',
            'retryLimit' => 0,
            'developmentMode' => false,
        ]);
        Yii::getLogger()->messages = [];

        $this->assertFalse($this->send($mailer));

        $this->assertSame(7, $mailer->lastError->getPrevious()->getCode(), 'connection refused expected');
        $categories = array_column(Yii::getLogger()->messages, 2);
        $this->assertContains('yii\\httpclient\\CurlTransport::send', $categories, 'the transport logged the request');
        $this->assertStringNotContainsString('SECRET-KEY', print_r(Yii::getLogger()->messages, true));
    }
}
