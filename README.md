SparkPost API Yii2 Mailer
======================
SparkPost API Mailer for Yii2  
[![Latest Stable Version](https://poser.pugx.org/djagya/yii2-sparkpost/v/stable)](https://packagist.org/packages/djagya/yii2-sparkpost) [![Tests](https://github.com/djagya/yii2-sparkpost/actions/workflows/tests.yml/badge.svg)](https://github.com/djagya/yii2-sparkpost/actions/workflows/tests.yml) [![Total Downloads](https://poser.pugx.org/djagya/yii2-sparkpost/downloads)](https://packagist.org/packages/djagya/yii2-sparkpost) [![License](https://poser.pugx.org/djagya/yii2-sparkpost/license)](https://packagist.org/packages/djagya/yii2-sparkpost)



Installation
------------

Requires PHP 8.1+, Yii 2.0.55+ and the `curl` and `fileinfo` extensions. The preferred way to install this extension is through [composer](http://getcomposer.org/download/).

```
composer require djagya/yii2-sparkpost
```

Upgrading from 0.4? See [Upgrading from 0.4](#upgrading-from-04).


Set Up
------

To use SparkPost you will need to have a [SparkPost Account](https://www.sparkpost.com/) (now Bird Email).

Once you have an account you will need to create an **API Key**.  
You can create as many API keys as you want, and it's best practice to create one for each website.  

For testing purposes, while you're waiting for domain verification, you can use a sandbox mode, which can be enabled in the extension's config.

Usage
-----

To use this extension, add the following code in your application configuration:

```php 
return [
    //....
    'components' => [
        'mailer' => [
            'class' => 'djagya\sparkpost\Mailer',
            'apiKey' => 'YOUR_API_KEY',
            'viewPath' => '@common/mail',
            'defaultEmail' => 'sender@example.com', // optional if 'adminEmail' app param is specified or 'useDefaultEmail' is false
        ],
    ],
];
```

If you want to disable default "from" and "reply to" email address for messages you can set `useDefaultEmail` to `false` in Mailer config, but then you must specify "from" email address for every message you send.

### EU region

Accounts in the SparkPost EU region use another API host:

```php 
'mailer' => [
    'class' => 'djagya\sparkpost\Mailer',
    'apiKey' => 'YOUR_API_KEY',
    'apiUrl' => 'https://api.eu.sparkpost.com/api/v1',
],
```

### Timeout and retries

Mailer sends one JSON `POST` to `<apiUrl>/transmissions` with [yii2-httpclient](https://github.com/yiisoft/yii2-httpclient) (cURL transport).

- `timeout` is the number of seconds a single request may take, 4 by default.
- `retryLimit` is how many times a failed send is retried, 5 by default; `0` sends only once. Only server errors (5xx), rate limiting (429) and failures to connect (the host can't be resolved or reached) are retried. A timeout or a cut answer is not, because the mail may already be sent; nor is any other 4xx answer (a wrong API key, a rejected transmission).
- `retryDelay` is the wait before the first retry in seconds, 0.2 by default; it doubles with every further retry, up to 5 seconds. A 429 answer with a `Retry-After` header in seconds is waited for that long instead (also at most 5 seconds).
- `httpClient` is the HTTP client: an instance, a component id, a class name, or a configuration array; a `class` you set must extend `djagya\sparkpost\HttpClient` (the plain `yii2-httpclient` Client logs the key and the body); a class name and an array are merged onto the default (`djagya\sparkpost\HttpClient` with `CurlTransport`), so `['requestConfig' => [...]]` is enough to set a proxy. The default client keeps the API key and the message out of the Yii log and profiler (yii2-httpclient writes every request there); **a client you bring yourself (an instance or a component id) must redact the `Authorization` header itself**, and must use `CurlTransport` or turn TLS verification on, as the default transport of yii2-httpclient doesn't verify certificates.

When the transmission still fails, the error is logged and `lastError` holds a `djagya\sparkpost\ApiException` with the HTTP status (`getStatusCode()`, `0` if there was no answer) and the raw response body (`getBody()`, SparkPost describes the error there). With `developmentMode` on (the default) that exception is also thrown; with it off `send()` returns `false`.

### Send an email

You can then send an email as follows:

```php
Yii::$app->mailer->compose('contact/html')
    ->setFrom('from@domain.com')
    ->setTo($to)
    ->setSubject($from)
    ->send();
```

After email was sent few properties are filled with last transmission information:

```php
$mailer = Yii::$app->mailer;

$mailer->lastTransmissionId; // string, id of the last transmission
$mailer->lastError; // ApiException with the status and the body of the failed response, null if the last send succeeded
$mailer->sentCount; // int, amount of successfuly sent messages
$mailer->rejectedCount; // int, amount of rejected messages
```

### Sandbox mode

To test email sending while your domain is not verified by Sparkpost you can use sandbox mode by setting `sandbox` option to true or use `setSandbox` directly for message.  
Besides that you must set "from" email address to sandbox Sparkpost domain. 

```php 
return [
    //....
    'components' => [
        'mailer' => [
            'class' => 'djagya\sparkpost\Mailer',
            'apiKey' => 'YOUR_API_KEY',
            'sandbox' => true,
            'defaultEmail' => 'test@SPARKPOST_SANDBOX_DOMAIN',
        ],
    ],
];
```

OR

```php 
Yii::$app->mailer->compose('contact/html')
    ->setSandbox(true)
    ->setFrom('test@SPARKPOST_SANDBOX_DOMAIN')
    ->setTo($to)
    ->setSubject($subject)
    ->send();
```

### Templates

Sparkpost templates are supported.  
When you use a template, template's "from" and "subject" params will be used and override specified by you values.

To set message template and it's substitution data (template context) you should either give an array with specified `template` key and template data as a second param:

```php 
Yii::$app->mailer->compose(['template' => 'sparkpost_template_id'], ['template_param' => 'value1', ...])
    ->setTo($to)
    ->send();
```

OR use `setTemplateId()` and `setSubstitutionData()` Message methods:

```php
Yii::$app->mailer->compose()
    ->setTemplateId('sparkpost_template_id')
    ->setSubstitutionData(['template_param' => 'value1', ...])
    ->setTo($to)
    ->send();
```

Besides that you can specify different set of template data, metadata, tags. You can specify these data for `To`, `Cc`, `Bcc` recipients.
To do that you need to pass an array of addresses, where `key` is email and `value` is an array with specified `metadata`, `tags` and/or recipient `name`:

```php
$to = [
    'example@mail.com' => [
        'name' => 'Recipient #1',
        'metadata' => [
            'key' => 'value',
        ],
        'substitution_data' => [
            'template_key' => 'value',
        ],
        'tags' => ['tag1', 'tag2'],
    ],
    // ... other possible addresses
];

Yii::$app->mailer->compose(['template' => 'sparkpost_template_id'], ['template_param' => 'value1', ...])
    ->setTo($to)
    ->send();
```

Upgrading from 0.4
-------------------

1.0.0 talks to the SparkPost API directly and no longer uses the `sparkpost/sparkpost` library. 0.4.x keeps working for apps on older PHP; to move to 1.0:

- Use PHP 8.1+ and Yii 2.0.55+ (older Yii versions have a security advisory; yii2-httpclient 2.0.16 also breaks on PHP 8.5), then `composer require djagya/yii2-sparkpost:^1.0`.
- The `httpAdapter` option (Ivory http adapters) is removed; use `httpClient` (see above). `sparkpostConfig` and `getSparkPost()` are removed too.
- A failed send throws `djagya\sparkpost\ApiException` (in development mode) instead of `SparkPost\APIResponseException`, and `lastError` is an `ApiException`. It has `getStatusCode()` and `getBody()` instead of `getAPICode()`, `getAPIMessage()` and `getAPIDescription()`.
- Retries now happen only for 5xx, 429 and failures to connect, with a growing delay (at most 5 seconds); before, every error was retried at once. A timeout is no longer retried, as the mail may be sent. `retryLimit` keeps its meaning.
- `options` of the message are passed to the API as given; 0.4 sent only `open_tracking`, `click_tracking`, `transactional`, `sandbox`, `start_time` and `inline_css`. A `DateTimeInterface` works as `start_time`.
- The default `return_path` (`default@sparkpostmail.com`) is no longer sent; set `setReturnPath()` if you need one.
- `use_draft_template` is now sent under `content`, where the API reads it (draft templates never worked in 0.4).
- `embed()` and `embedContent()` return `cid:NAME`, the value for `<img src="...">`, where NAME is the name the image is sent with, URL-encoded (`my logo.png` gives `cid:my%20logo.png`). An empty file name or content throws an `InvalidArgumentException`.
- `toSparkPostArray()` now returns the raw API request body (`campaign_id`, `content.*`, `options`, ...), not the keys of the old SDK.
- New: `apiUrl` (EU region), `timeout`, `retryDelay`.
- Fixed: embedded images (`embed()`, `embedContent()`) are now sent, and a Cc or Bcc recipient given with a name (`['cc@example.com' => 'Name']`) is now sent as a copy, not as a second main recipient.

Unit Testing
------------

```
composer install
vendor/bin/phpunit
```

The tests use a fake HTTP transport and never call SparkPost.

Logs
----

All mailer log messages are logged by `\Yii::error()`, `\Yii::warning()`, `\Yii::info()` under special category - `sparkpost-mailer`.

License
-------

The code for yii2-sparkpost is distributed under the terms of the MIT license (see [LICENSE](LICENSE)).
