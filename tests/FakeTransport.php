<?php

namespace djagya\sparkpost\tests;

use yii\httpclient\Request;
use yii\httpclient\Transport;

/**
 * Answers requests from a queue instead of the network, and remembers them.
 *
 * Each answer is either `[status, body]` (optionally with a third element, a list of extra header lines) or a Throwable to throw (a network error).
 */
class FakeTransport extends Transport
{
    /** @var array */
    public $answers = [];
    /** @var Request[] */
    public $requests = [];

    public function send($request)
    {
        $request->beforeSend();
        $request->prepare();
        $this->requests[] = $request;

        $answer = array_shift($this->answers);
        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        [$status, $body] = $answer;

        return $request->client->createResponse(
            $body,
            array_merge(["HTTP/1.1 $status Fake", 'Content-Type: application/json'], $answer[2] ?? [])
        );
    }
}
