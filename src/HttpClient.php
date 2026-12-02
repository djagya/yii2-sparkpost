<?php
/**
 * HttpClient class.
 *
 * @copyright Copyright (c) 2016 Danil Zakablukovskii
 * @package djagya/yii2-sparkpost
 * @author Danil Zakablukovskii <danil.kabluk@gmail.com>
 */

namespace djagya\sparkpost;

use yii\httpclient\Client;

/**
 * HttpClient is the default client of the Mailer.
 *
 * yii2-httpclient writes every request (headers and body) to the Yii log and the profiler. The API key and the
 * recipients must not end up there, so this client leaves the Authorization header and the body out of the log token.
 *
 * @author Danil Zakablukovskii <danil.kabluk@gmail.com>
 */
class HttpClient extends Client
{
    /**
     * @inheritdoc
     */
    public function createRequestLogToken($method, $url, $headers, $content)
    {
        $headers = array_filter($headers, function ($header) {
            return stripos($header, 'Authorization:') !== 0;
        });

        return parent::createRequestLogToken($method, $url, $headers, null);
    }
}
