# Changelog

## 1.0.0

- Breaking: needs PHP 8.1+ and Yii 2.0.55+ (older Yii versions have advisory PKSA-mxtc-f5ct-dqqd). The mailer calls the SparkPost REST API directly through `yiisoft/yii2-httpclient`; the `sparkpost/sparkpost` library and its abandoned HTTP adapters are gone.
- Breaking: removed `httpAdapter`, `sparkpostConfig` and `getSparkPost()`. Added `httpClient`, `apiUrl` (set `https://api.eu.sparkpost.com/api/v1` for the EU region), `timeout` and `retryDelay`.
- Breaking: a failed send throws (in development mode) and stores in `lastError` a `djagya\sparkpost\ApiException` with the HTTP status and body.
- Retries only on 5xx, 429 and failures to connect (curl errors 6 and 7), with a doubling delay of at most 5 seconds (a 429 answer's `Retry-After`, in seconds, is waited for instead, also at most 5). A timeout or a cut answer is not retried, as the mail may be sent; the other 4xx answers never are.
- The API key and the message body are kept out of the Yii log and profiler (the default `HttpClient`). A client you bring yourself must redact the `Authorization` header.
- A partial `httpClient` configuration, or a class name, is merged onto the default client, so it keeps `CurlTransport` and TLS verification.
- The body is encoded with `json_encode`, so a model or other `Arrayable` among the view params is not expanded into `substitution_data`. A message that can't be encoded (invalid UTF-8) fails like any other send error.
- A 2xx answer with a body that is not JSON, or has no `results`, counts as sent (0.4 did too) and logs a warning; `sentCount` is then the number of recipients sent.
- Breaking: message options are passed through as given (0.4 sent only `open_tracking`, `click_tracking`, `transactional`, `sandbox`, `start_time` and `inline_css`); `start_time` may be a `DateTimeInterface`. The default `return_path` (`default@sparkpostmail.com`) is no longer sent. `use_draft_template` is sent under `content` (draft templates never worked in 0.4).
- Breaking: `embed()` and `embedContent()` return `cid:NAME` (for `<img src>`), NAME being the name the image is sent with, made unique within the message and URL-encoded (RFC 2392).
- Requires `ext-fileinfo`.
- Breaking: `toSparkPostArray()` returns the raw API request body, not the keys of the old SDK.
- Breaking: `embed('')` and `embedContent('')` throw an `InvalidArgumentException` instead of returning the message.
- Fix: embedded images now reach `content.inline_images`.
- Fix: named Cc and Bcc recipients now carry `header_to`.
- Fix: the MIME type detected for attachments and embedded images no longer carries `; charset=binary`.
- Fix: `use_draft_template` is only sent when true, a recipients list id no longer adds a bogus recipient, and user data of a Cc or Bcc address given without a name is kept.
- Tests run on PHPUnit; CI runs PHP 8.1 to 8.5 on GitHub Actions. Travis, Codeception and the generated API docs are removed.
