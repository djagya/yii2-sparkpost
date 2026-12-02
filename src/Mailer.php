<?php
/**
 * Mailer class.
 *
 * @copyright Copyright (c) 2016 Danil Zakablukovskii
 * @package djagya/yii2-sparkpost
 * @author Danil Zakablukovskii <danil.kabluk@gmail.com>
 */

namespace djagya\sparkpost;

use yii\base\InvalidConfigException;
use yii\di\Instance;
use yii\helpers\ArrayHelper;
use yii\httpclient\Client;
use yii\httpclient\CurlTransport;
use yii\httpclient\Exception as HttpClientException;
use yii\mail\BaseMailer;

/**
 * Mailer consumes Message object and sends it through Sparkpost API.
 *
 * @see Message
 * @author Danil Zakablukovskii <danil.kabluk@gmail.com>
 */
class Mailer extends BaseMailer
{
    const LOG_CATEGORY = 'sparkpost-mailer';

    /** Seconds, the longest wait between two tries. */
    const MAX_RETRY_DELAY = 5;

    /**
     * How many times a failed send is retried, 0 to send only once.
     * Only server errors (5xx), 429 and failures to connect are retried; a timeout, a cut answer or any other
     * 4xx answer never is, as the mail may already have been sent.
     * @var int
     */
    public $retryLimit = 5;

    /**
     * Seconds to wait before the first retry; the wait doubles with every further retry, up to 5 seconds.
     * A 429 answer with a `Retry-After` header (in seconds) is waited for that long instead, also up to 5 seconds.
     * @var float
     */
    public $retryDelay = 0.2;

    /**
     * Seconds a single request may take.
     * @var int
     */
    public $timeout = 4;

    /**
     * SparkPost API base URL. For the EU region use "https://api.eu.sparkpost.com/api/v1".
     * @var string
     */
    public $apiUrl = 'https://api.sparkpost.com/api/v1';

    /**
     * The HTTP client used to talk to the API: an instance, a component id, a class name, or a configuration array;
     * a class name and an array are merged onto the default (HttpClient with CurlTransport). A `class` you set must
     * extend `djagya\sparkpost\HttpClient` (the plain yii\httpclient\Client logs the key and the body). The default client keeps
     * the API key out of the Yii log; an instance or a component id you bring must do that itself, and must use
     * CurlTransport or turn TLS verification on (the default transport of yii2-httpclient doesn't verify certificates).
     * @var Client|array|string
     */
    public $httpClient = [];

    /**
     * @var string SparkPost API Key, required.
     */
    public $apiKey;

    /**
     * Whether to use the sandbox mode.
     * You can send up to 50 messages.
     * You must set your 'from' address as a sandbox domain.
     * @var bool sandbox mode
     */
    public $sandbox = false;

    /**
     * Whether to use default email for 'from' and 'reply to' fields if they are empty.
     * @var bool default email usage
     */
    public $useDefaultEmail = true;

    /**
     * Default sender email.
     * If not specified, application name + params[adminEmail] will be used.
     * @var string default email
     */
    public $defaultEmail;

    /**
     * If the development mode is enabled, Mailer will throw an exception if something goes wrong.
     * If the development mode is disabled, Mailer will fail gracefully.
     * @var bool
     */
    public $developmentMode = true;

    /**
     * @inheritdoc
     */
    public $messageClass = 'djagya\sparkpost\Message';

    /** @var int amount of sent messages last 'sendMessage' call */
    public $sentCount = 0;
    /** @var int amount of rejected messages last 'sendMessage' call */
    public $rejectedCount = 0;
    /** @var string last transaction id */
    public $lastTransmissionId;
    /** @var null|ApiException last transmission exception (if any) */
    public $lastError;

    /**
     * @inheritdoc
     */
    public function init()
    {
        if (!$this->apiKey) {
            throw new InvalidConfigException('"' . get_class($this) . '::apiKey" must be set.');
        }

        if (!is_string($this->apiKey)) {
            throw new InvalidConfigException('"' . get_class($this) . '::apiKey" must be a string, ' .
                gettype($this->apiKey) . ' given.');
        }

        // A class name is built like a config array: on its own Instance::ensure would give it the default transport,
        // which doesn't verify the server certificate.
        if (is_string($this->httpClient) && class_exists($this->httpClient)) {
            $this->httpClient = ['class' => $this->httpClient];
        }
        if (is_array($this->httpClient)) {
            $this->httpClient = ArrayHelper::merge(
                ['class' => HttpClient::class, 'transport' => CurlTransport::class],
                $this->httpClient
            );
        }
        $this->httpClient = Instance::ensure($this->httpClient, Client::class);

        if ($this->useDefaultEmail && !$this->defaultEmail) {
            if (!isset(\Yii::$app->params['adminEmail'])) {
                throw new InvalidConfigException('You must set "' . get_class($this) .
                    '::defaultEmail" or have "adminEmail" key in application params or disable  "' . get_class($this) .
                    '::useDefaultEmail"');
            }

            $this->defaultEmail = \Yii::$app->name . '<' . \Yii::$app->params['adminEmail'] . '>';
        }
    }

    /**
     * Creates a new message instance and optionally composes its body content via view rendering.
     *
     * @param string|array $view the view to be used for rendering the message body. This can be:
     *
     * - a string, which represents the view name or path alias for rendering the HTML body of the email.
     *   In this case, the text body will be generated by applying `strip_tags()` to the HTML body.
     * - an array with ('html' and/or 'text' elements) OR 'template' element. The 'html' element refers to the view name or path alias
     *   for rendering the HTML body, while 'text' element is for rendering the text body. For example,
     *   `['html' => 'contact-html', 'text' => 'contact-text']`.
     *   If 'template' key is set, then stored template will be used for email.
     * - null, meaning the message instance will be returned without body content.
     *
     * The view to be rendered can be specified in one of the following formats:
     *
     * - path alias (e.g. "@app/mail/contact");
     * - a relative view name (e.g. "contact") located under [[viewPath]].
     *
     * @param array $params the parameters (name-value pairs) that will be extracted and made available in the view file or template.
     * @return Message message instance.
     */
    public function compose($view = null, array $params = [])
    {
        if (is_array($view) && isset($view['template'])) {
            /** @var Message $message */
            $message = parent::compose();
            $message->setTemplateId($view['template']);
        } else {
            $message = parent::compose($view, $params);
        }

        // make given params also available as substitution data
        $message->setSubstitutionData($params);

        if ($this->sandbox) {
            $message->setSandbox(true);
        }

        // set default message sender email
        if ($this->useDefaultEmail) {
            if (!$message->getFrom()) {
                $message->setFrom($this->defaultEmail);
            }
            if (!$message->getReplyTo()) {
                $message->setReplyTo($this->defaultEmail);
            }
        }

        return $message;
    }

    /**
     * Refer to the error codes descriptions to see details.
     *
     * @link https://support.sparkpost.com/customer/en/portal/articles/2140916-extended-error-codes Errors descriptions
     * @param Message $message
     * @return bool
     * @throws ApiException in development mode, when the API refuses the transmission or can't be reached
     */
    protected function sendMessage($message)
    {
        // Clear info about last transmission.
        $this->lastTransmissionId = $this->lastError = null;
        $this->sentCount = $this->rejectedCount = 0;

        if (!$message->getTo()) {
            \Yii::warning('Message was not sent, because "to" recipients list is empty', self::LOG_CATEGORY);

            return false;
        }

        try {
            return $this->internalSend($message);
        } catch (ApiException $e) {
            $this->lastError = $e;
            \Yii::error("An error occurred in mailer: {$e->getMessage()}, status: {$e->getStatusCode()}, body: {$e->getBody()}",
                self::LOG_CATEGORY);

            if ($this->developmentMode) {
                throw $e;
            }

            return false;
        }
    }

    /**
     * @param Message $message
     * @return bool
     * @throws ApiException
     */
    protected function internalSend($message)
    {
        $payload = $message->toSparkPostArray();
        $result = $this->postTransmission($payload);
        if (!isset($result['results'])) {
            // The API answered 2xx, so the mail was most likely accepted; false would invite a resend.
            // The number of accepted recipients is unknown: sentCount is a best guess, all the recipients sent
            // (1 when a stored recipients list is used).
            $this->sentCount = count($payload['recipients']);
            \Yii::warning('SparkPost answered 2xx with a body that is not JSON or has no "results", the mail is taken as sent',
                self::LOG_CATEGORY);

            return true;
        }

        $this->lastTransmissionId = ArrayHelper::getValue($result, 'results.id');

        // Rejected messages.
        $this->rejectedCount = (int)ArrayHelper::getValue($result, 'results.total_rejected_recipients', 0);
        if ($this->rejectedCount > 0) {
            \Yii::info("Transmission #{$this->lastTransmissionId}: {$this->rejectedCount} rejected",
                self::LOG_CATEGORY);
        }

        // Sent messages.
        $this->sentCount = (int)ArrayHelper::getValue($result, 'results.total_accepted_recipients', 0);
        if ($this->sentCount === 0) {
            \Yii::info("Transmission #{$this->lastTransmissionId} was rejected: all {$this->rejectedCount} rejected",
                self::LOG_CATEGORY);

            return false;
        }

        return true;
    }

    /**
     * Posts the transmission to the API, retrying up to `retryLimit` times when a retry is safe.
     *
     * @param array $payload
     * @return array|null the decoded response body, null if it is not JSON
     * @throws ApiException on any failure that isn't retried at once, or once the retries are used up
     */
    private function postTransmission(array $payload)
    {
        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ApiException('The message can\'t be encoded to JSON: ' . $e->getMessage(), 0, '', $e);
        }

        for ($retry = 0; ; $retry++) {
            try {
                return $this->post($json);
            } catch (ApiException $e) {
                if (!$this->isRetryable($e) || $retry >= $this->retryLimit) {
                    throw $e;
                }
                $delay = $e->getRetryAfter() ?? $this->retryDelay * (2 ** $retry);
                $this->wait(min(self::MAX_RETRY_DELAY, $delay));
            }
        }
    }

    /**
     * A retry is safe when the API says it is busy (5xx, 429) or when the request never got to the API:
     * the host can't be resolved (curl error 6) or reached (7). After a timeout or a cut answer the mail may be sent.
     *
     * @param ApiException $e
     * @return bool
     */
    private function isRetryable(ApiException $e)
    {
        $status = $e->getStatusCode();
        if ($status > 0) {
            return $status >= 500 || $status === 429;
        }

        $previous = $e->getPrevious();

        return $previous instanceof HttpClientException && in_array($previous->getCode(), [6, 7], true);
    }

    /**
     * Pauses before a retry.
     * @param float $seconds
     */
    protected function wait($seconds)
    {
        usleep((int)($seconds * 1000000));
    }

    /**
     * @param string $json the request body
     * @return array|null the decoded response body, null if it is not JSON
     * @throws ApiException unless the API answers 2xx; status 0 means no answer was received
     */
    private function post($json)
    {
        try {
            $response = $this->httpClient->post(
                rtrim($this->apiUrl, '/') . '/transmissions',
                $json,
                ['Authorization' => $this->apiKey, 'Content-Type' => 'application/json'],
                ['timeout' => $this->timeout]
            )->send();
            $status = (int)$response->getStatusCode();
        } catch (HttpClientException $e) {
            throw new ApiException('SparkPost API is unreachable: ' . $e->getMessage(), 0, '', $e);
        }

        $body = (string)$response->getContent();
        if (!$response->getIsOk()) {
            $retryAfter = trim((string)$response->getHeaders()->get('Retry-After'));

            throw new ApiException('SparkPost API answered with HTTP ' . $status, $status, $body, null,
                $status === 429 && ctype_digit($retryAfter) ? (int)$retryAfter : null);
        }

        return json_decode($body, true);
    }
}
