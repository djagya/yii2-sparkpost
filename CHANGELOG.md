# Changelog

## 1.0.0

- Breaking: needs PHP 8.1+ and Yii 2.0.50+. The mailer calls the SparkPost REST API directly through `yiisoft/yii2-httpclient`; the `sparkpost/sparkpost` library and its abandoned HTTP adapters are gone.
- Breaking: removed `httpAdapter`, `sparkpostConfig` and `getSparkPost()`. Added `httpClient`, `apiUrl` (set `https://api.eu.sparkpost.com/api/v1` for the EU region), `timeout` and `retryDelay`.
- Breaking: a failed send throws (in development mode) and stores in `lastError` a `djagya\sparkpost\ApiException` with the HTTP status and body.
- Retries only on 5xx and network errors, with a doubling delay; a 4xx is never retried.
- Fix: embedded images now reach `content.inline_images`.
- Fix: named Cc and Bcc recipients now carry `header_to`.
- Fix: the MIME type detected for attachments and embedded images no longer carries `; charset=binary`.
- Fix: `use_draft_template` is only sent when true, a recipients list id no longer adds a bogus recipient, and user data of a Cc or Bcc address given without a name is kept.
- Tests run on PHPUnit; CI runs PHP 8.1 to 8.5 on GitHub Actions. Travis, Codeception and the generated API docs are removed.
