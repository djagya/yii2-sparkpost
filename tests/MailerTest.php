<?php

namespace djagya\sparkpost\tests;

use djagya\sparkpost\ApiException;
use djagya\sparkpost\Mailer;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\base\InvalidConfigException;
use yii\httpclient\Client;
use yii\httpclient\CurlTransport;
use yii\httpclient\Exception as HttpClientException;

class MailerTest extends TestCase
{
    private const OK = [200, '{"results":{"total_accepted_recipients":1,"total_rejected_recipients":0,"id":"transaction-id"}}'];
    private const SERVER_ERROR = [503, '{"errors":[{"message":"Service unavailable"}]}'];
    private const UNAUTHORIZED = [401, '{"errors":[{"message":"Unauthorized."}]}'];

    protected function setUp(): void
    {
        new \yii\console\Application(['id' => 'app', 'basePath' => __DIR__]);
    }

    /**
     * Builds a mailer whose requests are answered by a FakeTransport; retries don't wait.
     */
    private function mailer(array $answers, array $config = []): Mailer
    {
        return new Mailer($config + [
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

    public function testNetworkErrorIsRetried()
    {
        $mailer = $this->mailer([new HttpClientException('Curl error: #28 - timed out'), self::OK]);

        $this->assertTrue($this->send($mailer));
        $this->assertCount(2, $this->transport($mailer)->requests);
    }

    public function testNetworkErrorSurfacesAsApiException()
    {
        $error = new HttpClientException('Curl error: #28 - timed out');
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
}
