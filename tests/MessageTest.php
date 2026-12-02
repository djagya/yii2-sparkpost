<?php

namespace djagya\sparkpost\tests;

use djagya\sparkpost\Mailer;
use djagya\sparkpost\Message;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\base\NotSupportedException;
use yii\helpers\FileHelper;

class MessageTest extends TestCase
{
    protected function setUp(): void
    {
        new \yii\console\Application([
            'id' => 'app',
            'basePath' => __DIR__,
            'components' => [
                'mailer' => new Mailer(['apiKey' => 'string', 'useDefaultEmail' => false]),
            ],
        ]);
    }

    public function testCreateMessage()
    {
        $this->assertInstanceOf(Message::class, Yii::$app->mailer->compose());
    }

    public function testUnsupportedCharset()
    {
        $this->expectException(NotSupportedException::class);
        (new Message())->setCharset('charset');
    }

    public function testSetGet()
    {
        $message = new Message();

        $this->assertEmpty($message->getCharset());

        $subject = 'Test Subject';
        $message->setSubject($subject);
        $this->assertEquals($subject, $message->getSubject(), 'Unable to set subject!');

        $from = 'from@somedomain.com';
        $message->setFrom($from);
        $this->assertStringContainsString($from, $message->getFrom(), 'Unable to set from!');

        $replyTo = 'reply-to@somedomain.com';
        $message->setReplyTo($replyTo);
        $this->assertStringContainsString($replyTo, $message->getReplyTo(), 'Unable to set replyTo!');

        $to = 'someuser@somedomain.com';
        $message->setTo($to);
        $this->assertContains($to, $message->getTo(), 'Unable to set to!');

        $cc = 'ccuser@somedomain.com';
        $message->setCc($cc);
        $this->assertContains($cc, $message->getCc(), 'Unable to set cc!');

        $bcc = 'bccuser@somedomain.com';
        $message->setBcc($bcc);
        $this->assertContains($bcc, $message->getBcc(), 'Unable to set bcc!');

        $template = 'template-id';
        $message->setTemplateId($template);
        $this->assertEquals($template, $message->getTemplateId());

        $campaign = 'campaign-id';
        $message->setCampaign($campaign);
        $this->assertEquals($campaign, $message->getCampaign());

        $description = 'description';
        $message->setDescription($description);
        $this->assertEquals($description, $message->getDescription());

        $metadata = [
            'key' => 'value',
            'key1' => 'value1',
        ];
        $message->setMetadata($metadata);
        $this->assertEquals($metadata, $message->getMetadata());
    }

    public function testSubstitutionData()
    {
        $message = new Message();

        $data = [
            'key' => 'value',
            'ke1' => 'value',
            'keykey' => [
                '123',
                '456',
                '789',
            ],
        ];
        $message->setSubstitutionData($data);
        $this->assertEquals($data, $message->getSubstitutionData());
    }

    public function testMultipleToAndCcBcc()
    {
        $message = new Message();

        $recipients = [
            'email1@ex.com',
            'email2@ex.com' => 'name',
            'email3@ex.com',
            'email4@ex.com' => 'name1',
        ];

        $message->setTo($recipients);
        $this->assertEquals($recipients, $message->getTo());

        // check if cc, bcc do not affect 'to'
        $cc = 'email1@ex.com';
        $message->setCc($cc);

        $bcc = [
            'bcc@ex.com',
            'bcc1@ex.com' => 'bcc name',
        ];
        $message->setBcc($bcc);

        $this->assertEquals($recipients, $message->getTo());

        $this->assertEquals([$cc], $message->getCc());
        $this->assertEquals($bcc, $message->getBcc());
    }

    public function testRecipientsReset()
    {
        $recipients = [
            'email1@ex.com',
            'email2@ex.com' => 'name',
            'email3@ex.com',
            'email4@ex.com' => 'name1',
        ];

        foreach (['To', 'Cc', 'Bcc'] as $kind) {
            $message = new Message();
            $set = "set$kind";
            $get = "get$kind";

            $message->$set($recipients);
            $this->assertEquals($recipients, $message->$get());

            // reset recipients
            $message->$set('email1@ex.com');
            $this->assertEquals(['email1@ex.com'], $message->$get());
            $message->$set('');
            $this->assertEmpty($message->$get());
        }
    }

    public function testAttachFile()
    {
        $message = new Message();

        $fileName = __FILE__;
        $message->attach($fileName);

        $attachments = $message->getAttachments();
        $this->assertCount(1, $attachments);
        $attachment = $attachments[0];
        $this->assertEquals($attachment['name'], basename($fileName));
        $this->assertEquals($attachment['type'], FileHelper::getMimeType($fileName));
        $this->assertEquals($attachment['data'], base64_encode(file_get_contents($fileName)));

        $message->attach($fileName);
        $this->assertCount(2, $message->getAttachments());
    }

    public function testAttachContent()
    {
        $message = new Message();

        $fileName = 'test.txt';
        $fileContent = 'Test attachment content';
        $message->attachContent($fileContent, ['fileName' => $fileName]);

        $attachments = $message->getAttachments();
        $this->assertCount(1, $attachments);
        $attachment = $attachments[0];
        $this->assertEquals($attachment['name'], $fileName);
        $this->assertEquals($attachment['data'], base64_encode($fileContent));

        $message->attachContent($fileContent);
        $attachments = $message->getAttachments();
        $this->assertCount(2, $attachments);
        $this->assertEquals('file_1', $attachments[1]['name']);
    }

    public function testEmbedFile()
    {
        $message = new Message();

        $fileName = __DIR__ . '/test_image.png';

        $cid = $message->embed($fileName);
        $this->assertEquals('cid:test_image.png', $cid);

        $images = $message->getImages();
        $this->assertCount(1, $images);
        $image = $images[0];
        $this->assertEquals($image['name'], 'test_image.png');
        $this->assertEquals($image['type'], FileHelper::getMimeType($fileName));
        $this->assertEquals($image['data'], base64_encode(file_get_contents($fileName)));

        $cid1 = $message->embed($fileName);
        $this->assertEquals('cid:1-test_image.png', $cid1);
        $this->assertCount(2, $message->getImages());
    }

    public function testEmbedContent()
    {
        $message = new Message();

        $fileName = __DIR__ . '/test_image.png';

        $cid = $message->embedContent(file_get_contents($fileName), ['fileName' => 'test_image.png']);
        $this->assertEquals('cid:test_image.png', $cid);

        $images = $message->getImages();
        $this->assertCount(1, $images);
        $image = $images[0];
        $this->assertEquals($image['name'], 'test_image.png');
        $this->assertEquals($image['data'], base64_encode(file_get_contents($fileName)));

        $cid1 = $message->embedContent(file_get_contents($fileName));
        $images = $message->getImages();
        $this->assertCount(2, $images);
        $this->assertEquals('image_1', $images[1]['name']);
        $this->assertEquals('cid:image_1', $cid1);
    }

    public function testEmbeddedCidMatchesTheSentName()
    {
        $message = (new Message())->setTo('to@ex.com');
        $content = file_get_contents(__DIR__ . '/test_image.png');

        $cids = [
            $message->embedContent($content, ['fileName' => 'logo.png']),
            $message->embedContent($content, ['fileName' => 'logo.png']),
            $message->embedContent($content),
        ];

        $names = array_column($message->toSparkPostArray()['content']['inline_images'], 'name');
        $this->assertSame(['logo.png', '1-logo.png', 'image_2'], $names);
        $this->assertSame(['cid:logo.png', 'cid:1-logo.png', 'cid:image_2'], $cids);
    }

    public function testEmbeddedCidIsUrlEncodedButTheSentNameIsNot()
    {
        $message = (new Message())->setTo('to@ex.com');
        $content = file_get_contents(__DIR__ . '/test_image.png');

        $this->assertSame('cid:my%20logo.png', $message->embedContent($content, ['fileName' => 'my logo.png']));
        $this->assertSame('cid:plain_Name-1.png', $message->embedContent($content, ['fileName' => 'plain_Name-1.png']));
        $names = array_column($message->toSparkPostArray()['content']['inline_images'], 'name');
        $this->assertSame(['my logo.png', 'plain_Name-1.png'], $names);
    }

    public function testEmptyEmbedIsRefused()
    {
        $message = new Message();

        foreach (['embed', 'embedContent'] as $method) {
            foreach (['', null] as $empty) {
                try {
                    $message->$method($empty);
                    $this->fail("$method(" . var_export($empty, true) . ') must throw');
                } catch (\InvalidArgumentException $e) {
                    $this->assertCount(0, $message->getImages());
                }
            }
        }
    }

    public function testAttachWithoutFileNameIsIgnored()
    {
        $message = new Message();

        $this->assertSame($message, $message->attach(''));
        $this->assertSame($message, $message->attach(null));
        $this->assertSame([], $message->getAttachments());
    }

    public function testStartTimeAsDateTimeIsFormatted()
    {
        $message = (new Message())->setTo('to@ex.com')
            ->setOptions(['start_time' => new \DateTimeImmutable('2026-12-02 08:00:00', new \DateTimeZone('-04:00'))]);

        $this->assertSame('2026-12-02T08:00:00-04:00', $message->toSparkPostArray()['options']['start_time']);
    }

    private function userData()
    {
        return [
            'name' => 'Recipient #1',
            'metadata' => ['key' => 'value'],
            'substitution_data' => ['template_key' => 'value'],
            'tags' => ['tag1', 'tag2'],
        ];
    }

    public function testUserData()
    {
        $message = new Message();
        $expected = [
            'example@mail.com' => [
                'metadata' => ['key' => 'value'],
                'substitution_data' => ['template_key' => 'value'],
                'tags' => ['tag1', 'tag2'],
            ],
        ];

        // To
        $message->setTo(['example@mail.com' => $this->userData()]);
        $this->assertEquals(['example@mail.com' => 'Recipient #1'], $message->getTo());
        $this->assertEquals($expected, $message->getUserData());

        // The API recipients
        $this->assertEquals([
            [
                'address' => ['email' => 'example@mail.com', 'name' => 'Recipient #1'],
                'metadata' => ['key' => 'value'],
                'substitution_data' => ['template_key' => 'value'],
                'tags' => ['tag1', 'tag2'],
            ],
        ], $message->toSparkPostArray()['recipients']);

        // Cc
        $message->setCc(['example@mail.com' => $this->userData()]);
        $this->assertEquals(['example@mail.com' => 'Recipient #1'], $message->getCc());
        $this->assertEquals($expected, $message->getUserData());

        // Bcc
        $message->setBcc(['example@mail.com' => $this->userData()]);
        $this->assertEquals(['example@mail.com' => 'Recipient #1'], $message->getBcc());
        $this->assertEquals($expected, $message->getUserData());
    }

    public function testCcWithoutNameKeepsUserData()
    {
        $message = (new Message())->setTo('to@ex.com')->setCc(['cc@ex.com' => ['metadata' => ['key' => 'value']]]);

        $recipients = $message->toSparkPostArray()['recipients'];

        $this->assertSame(['key' => 'value'], $recipients[1]['metadata']);
    }

    public function testApiBody()
    {
        $message = (new Message())
            ->setFrom('from@ex.com')
            ->setReplyTo('reply@ex.com')
            ->setSubject('Subject')
            ->setHtmlBody('<b>html</b>')
            ->setTextBody('text')
            ->setTo(['to@ex.com' => 'To Name'])
            ->setCampaign('campaign')
            ->setDescription('description')
            ->setMetadata(['key' => 'value'])
            ->setSubstitutionData(['name' => 'Bob'])
            ->setReturnPath('bounce@ex.com')
            ->setOptions(['open_tracking' => false, 'click_tracking' => true, 'transactional' => true, 'inline_css' => true, 'start_time' => 'now'])
            ->setSandbox(true)
            ->attachContent('data', ['fileName' => 'a.txt', 'contentType' => 'text/plain']);

        $this->assertSame([
            'campaign_id' => 'campaign',
            'description' => 'description',
            'metadata' => ['key' => 'value'],
            'substitution_data' => ['name' => 'Bob'],
            'return_path' => 'bounce@ex.com',
            'options' => [
                'open_tracking' => false,
                'click_tracking' => true,
                'transactional' => true,
                'inline_css' => true,
                'start_time' => 'now',
                'sandbox' => true,
            ],
            'recipients' => [['address' => ['email' => 'to@ex.com', 'name' => 'To Name']]],
            'content' => [
                'from' => 'from@ex.com',
                'subject' => 'Subject',
                'html' => '<b>html</b>',
                'text' => 'text',
                'reply_to' => 'reply@ex.com',
                'attachments' => [['type' => 'text/plain', 'name' => 'a.txt', 'data' => base64_encode('data')]],
            ],
        ], $message->toSparkPostArray());
    }

    public function testTemplateBody()
    {
        $message = (new Message())->setTo('to@ex.com')->setTemplateId('tpl')->setUseDraftTemplate(true);

        $this->assertSame(['template_id' => 'tpl', 'use_draft_template' => true], $message->toSparkPostArray()['content']);
    }

    public function testRfc822Body()
    {
        $message = (new Message())->setTo('to@ex.com')->setRfc822('raw mime');

        $this->assertSame(['email_rfc822' => 'raw mime'], $message->toSparkPostArray()['content']);
    }

    public function testRecipientsListBody()
    {
        $message = (new Message())->setTo('to@ex.com')->setRecipientsListId('list-1');

        $this->assertSame(['list_id' => 'list-1'], $message->toSparkPostArray()['recipients']);
    }

    public function testEmbeddedImageReachesInlineImages()
    {
        $message = (new Message())->setTo('to@ex.com');
        $message->embedContent(file_get_contents(__DIR__ . '/test_image.png'), ['fileName' => 'logo.png']);

        $content = $message->toSparkPostArray()['content'];

        $this->assertSame(
            [['type' => 'image/png', 'name' => 'logo.png', 'data' => base64_encode(file_get_contents(__DIR__ . '/test_image.png'))]],
            $content['inline_images']
        );
    }

    public function testCcAndBccHeaderTo()
    {
        $message = (new Message())->setTo(['to@ex.com' => 'To', 'to2@ex.com'])->setCc('cc@ex.com')->setBcc('bcc@ex.com');

        $array = $message->toSparkPostArray();

        $this->assertSame('"To" <to@ex.com>,to2@ex.com', $array['recipients'][2]['address']['header_to']);
        $this->assertSame('"To" <to@ex.com>,to2@ex.com', $array['recipients'][3]['address']['header_to']);
        $this->assertSame(['Cc' => 'cc@ex.com'], $array['content']['headers']);
    }

    public function testNamedCcHasHeaderTo()
    {
        $message = (new Message())->setTo('to@ex.com')->setCc(['cc@ex.com' => 'Carl']);

        $this->assertSame(
            ['email' => 'cc@ex.com', 'name' => 'Carl', 'header_to' => 'to@ex.com'],
            $message->toSparkPostArray()['recipients'][1]['address']
        );
        $this->assertSame(['Cc' => '"Carl" <cc@ex.com>'], $message->toSparkPostArray()['content']['headers']);
    }

    public function testNamedBccHasHeaderTo()
    {
        $message = (new Message())->setTo('to@ex.com')->setBcc(['bcc@ex.com' => 'Bob']);

        $this->assertSame(
            ['email' => 'bcc@ex.com', 'name' => 'Bob', 'header_to' => 'to@ex.com'],
            $message->toSparkPostArray()['recipients'][1]['address']
        );
    }
}
