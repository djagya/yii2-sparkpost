<?php
/**
 * ApiException class.
 *
 * @copyright Copyright (c) 2016 Danil Zakablukovskii
 * @package djagya/yii2-sparkpost
 * @author Danil Zakablukovskii <danil.kabluk@gmail.com>
 */

namespace djagya\sparkpost;

/**
 * ApiException is thrown when SparkPost refuses a transmission or can't be reached.
 *
 * @author Danil Zakablukovskii <danil.kabluk@gmail.com>
 */
class ApiException extends \RuntimeException
{
    private $_statusCode;
    private $_body;
    private $_retryAfter;

    /**
     * @param string $message
     * @param int $statusCode HTTP status of the answer, 0 if there was no answer (network error, timeout)
     * @param string $body raw body of the answer
     * @param \Throwable|null $previous
     * @param int|null $retryAfter seconds the API asked to wait before the next try (`Retry-After` of a 429 answer)
     */
    public function __construct($message, $statusCode, $body, ?\Throwable $previous = null, $retryAfter = null)
    {
        parent::__construct($message, 0, $previous);
        $this->_statusCode = $statusCode;
        $this->_body = $body;
        $this->_retryAfter = $retryAfter;
    }

    /**
     * @return int HTTP status of the answer, 0 if there was no answer
     */
    public function getStatusCode()
    {
        return $this->_statusCode;
    }

    /**
     * @return string raw body of the answer, SparkPost describes the errors there as JSON
     */
    public function getBody()
    {
        return $this->_body;
    }

    /**
     * @return int|null seconds the API asked to wait before the next try, null if it didn't
     */
    public function getRetryAfter()
    {
        return $this->_retryAfter;
    }
}
