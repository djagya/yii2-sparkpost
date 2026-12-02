<?php

namespace djagya\sparkpost\tests;

use djagya\sparkpost\Mailer;

/**
 * A Mailer that records the waits between retries instead of sleeping.
 */
class RecordingMailer extends Mailer
{
    /** @var float[] */
    public $waits = [];

    protected function wait($seconds)
    {
        $this->waits[] = $seconds;
    }
}
