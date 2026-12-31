
# Changelog of CeusMedia/REST

## 0.6.2 (2026-12-31)

- System
  - Require CeusMedia/Router 0.7.1 or later, since generating OpenAPI documents fails with 0.7.0.
  - Routes of several sources are not combined anymore by CeusMedia/Router 0.7.1: they are loaded from the first source having data. **Action needed**, if you use `routesFile` together with `routesFolder` or call `addRouterRegistrySource()` several times: move all route files into one folder or add single routes by `$server->getRouter()->addRoute( $route )`.
  - Determine allowed methods for `404`, `405` and automatic `OPTIONS` responses with one route resolution per HTTP method instead of one per route, avoiding quadratic costs on large route tables.
  - Resolve format extensions in paths (e.g. `/users.json`) before answering `405`, if another route matches the full path by another method only (e.g. `DELETE /:name`).
  - Include methods available by format extension in the `Allow` header of `405` and automatic `OPTIONS` responses; `OPTIONS` on paths with format extension (e.g. `/users.json`) is answered automatically, too.
  - Answer fatal PHP errors in the format requested by the path extension (e.g. `/users.json`) again, instead of the format negotiated by the `Accept` header only.
  - Send `Vary: Accept` with every response whose format is negotiated by the `Accept` header, including errors and `304`, so caches do not mix up formats of the same URL.
  - Append the format to the `ETag` set by a controller (e.g. `"v1"` is sent as `"v1-json"`), if the format is negotiated by the `Accept` header, so formats of the same URL do not share a validator. Controllers comparing `If-Match` or `If-None-Match` on their own must consider this suffix.
  - Client: limit connecting to 10 seconds and a whole request to 60 seconds by default (was: 300 seconds and unlimited), so a hanging server does not block the process. Override with `CURLOPT_CONNECTTIMEOUT` and `CURLOPT_TIMEOUT` (`0` for no limit), e.g. for long-running requests.

- Features
  - Derive own exceptions from those of CeusMedia/Common: `AccessDeniedException` from `Access`, `ValidationException` from `Validation`, `Client\RequestException` from `IO` (with the URL as resource) and `Client\ResponseException` from `Runtime`. All are still a `RuntimeException`, but are now caught by handlers of the Common classes, too.
  - Log description and suggestion of exceptions of CeusMedia/Common, including previous exceptions. They are not sent to clients.
  - Answer exceptions `NotFound`, `Access` and `Validation` of CeusMedia/Common with `404`, `403` and `422` (was: `500`), if thrown by the application without an HTTP status as code. Errors of `Validation` are sent as `fields`.
  - Option `accessControl.allowOrigin` accepts a list of origins. `PATCH` and header `Content-Type` are allowed by default, so browsers can send JSON from allowed origins.
  - Add `AccessCheck\RedisRateLimitCache` for atomic Redis rate-limit counter increments across workers and hosts.

- Fixes
  - Format `XML` sends XML as `application/xml` (was: serialized PHP as `application/xhtml+xml`). It is not used for `Accept: application/xhtml+xml` anymore. **Action needed**, if clients unserialize these responses: use format `PHP` instead.
  - Answer unknown HTTP methods, e.g. `PROPFIND`, with `501 Not Implemented` in the negotiated format (was: `500` by a fatal error for each such request, filling the log). `AccessCheck\RateLimit` counts these requests, too.
  - Setting `accessControl` or `accessControl.allowOrigin` to `NULL` or `FALSE` disables CORS headers (was: `500` for every request).
  - Answer exceptions whose code is no HTTP status, e.g. `PDOException` with SQLSTATE `42S02`, by a regular `500` and log the actual error (was: treated as status, ending in a fatal error which concealed the cause and skipped response observers).
  - Log exceptions completely, if their class name or message contains a null byte, e.g. those of anonymous classes.
  - `AccessCheck\RateLimit`: use an own folder for lock files per system user. Before, applications of a second user on the same host answered all limited requests with `500`. Requests are counted without lock and a warning is logged, if locking is not possible.

- Security
  - Do not send error responses of other services to clients, if a controller requests them by `CeusMedia\REST\Client` and does not catch the `ResponseException`. The status is kept, the response is logged.
  - `AccessCheck\FailureLimit` logs a warning if used with a cache made for `RateLimit`, e.g. `RedisRateLimitCache`, since it does not stop concurrent attempts there. Use `RedisFailureStore` instead.
  - Do not allow scripts of all websites to read responses by default: `accessControl.allowOrigin` is not set anymore (was: `*`). **Action needed**, if browsers use the API from another origin: set the allowed origins, e.g. `'accessControl' => ['allowOrigin' => ['https://app.example.org']]`.
  - `AccessCheck\RateLimit` and `AccessCheck\FailureLimit` count IPv6 clients by `/64` network instead of single address, since clients could avoid the limits by using a new address for each request. Set another size by the new argument `ipv6PrefixLength`. IPv4 clients behind a NAT64 translator (`64:ff9b::/96`) are counted by their IPv4 address.
  - `AccessCheck\FailureLimit` accepts an atomic store, so concurrent requests cannot exceed the limit anymore. Use the new `AccessCheck\RedisFailureStore` (PHP extension `redis`) or implement `AccessCheck\FailureStoreInterface`. **Action needed:** with a PSR-16 cache, any number of concurrent requests still passes the limit.
  - Do not send messages of exceptions with code `4xx` and of `OutOfRangeException` to clients, if created within an installed package (Composer's `vendor` folder, including packages linked from there), since they may contain internal details. The status is kept, the message is generic and the exception is logged. Exceptions of packages can implement `Server\Response\PublicMessageInterface` to have their message shown. This includes exceptions of CeusMedia/Common created by `create()`, which name the entry script as their origin.
  - `AccessCheck\RateLimit` limits requests without route, too: `404`, `405` and automatic `OPTIONS` responses were not limited. They have the limit of the default group, or of the new argument `unroutedGroup`, with an own counter. Own access checks can support such requests by `AccessCheck\UnroutedAccessCheckInterface`.
  - `Controller::validateInput()` returns fields having a rule only (was: the whole input), so clients cannot smuggle in additional fields. Add an empty rule list for fields to be accepted without validation, e.g. `'comment' => []`.
  - Drop cache headers set by a controller (`Cache-Control`, `Expires`, `Pragma`, `ETag`, `Last-Modified`), if it fails by an exception or a fatal error, so errors are not cached publicly by a policy meant for the result. Headers of option `responseHeaders` are kept. To send a cacheable error, set status and headers and return the content instead of throwing.
  - `AccessCheck\User`: failed logins of unknown users and of users with plain text passwords take as long as those of users with hashed passwords, so existing user names cannot be guessed by response time.
  - Format `HTML`: escape all content, including error messages (was: sent as given, allowing cross-site scripting by user input). Controllers returning finished HTML must wrap it: `return new RawHtml( $html )` (`Server\Format\RawHtml`). Objects of `UI\HTML\Tag` are sent as HTML, other `Renderable` objects are rendered and escaped.
  - Formats `PHP` and `XML`: do not expose protected and private properties of returned objects. Objects are now sent as arrays of their public data, following the rules of `JSON` (public properties, `jsonSerialize()`, values of backed enums), instead of serialized class instances.
  - Client: do not send the body of a former `post()` or `put()` again with following `get()` and `delete()` requests.
  - Client: `setBasicAuth()` no longer sends the credentials a second time in a misnamed `Authentication` header; the regular `Authorization` header is unchanged.
  - Client: do not instantiate objects from responses in format `PHP`, they are decoded as `__PHP_Incomplete_Class`. Arrays and scalar values are not affected.

## 0.6.1 (2026-12-29)

- System
  - Organize error formatter types under `Server\Response` and remove their previous top-level aliases.
  - Organize access-control types under `Server\AccessCheck` and remove their previous top-level aliases.
  - Remove the previous top-level aliases for request-body, validation and OpenAPI types; use their `Server\Request`, `Server\Validation` and `Server\OpenApi` names.
  - Introduce an internal request pipeline and request-scoped context for request processing.
  - Compose the ordered request middleware in a dedicated kernel factory.
  - Move request-pipeline component ownership, PHP error-handler registration, and request execution into `ServerRuntime`; stop retaining protected `Server::$formats`, `Server::$errorFormatter` and `Server::$responseHeaderConfigurator` fields. Subclasses should configure formats through constructor options, errors with `setErrorFormatter()`, and response headers through `responseHeaders` and `accessControl` options.
  - Centralize capture of the HTTP request state and output-buffer level in `RequestContext`.
  - Keep the legacy controller context and output-buffer validation at the `Server` dispatch boundary; runtime and middleware depend on `ControllerDispatcherInterface` instead of the framework adapter.
  - Centralize response-header, route-source and format setup in `ServerInitializer`.
  - Remove the protected `Server::importServerVariablesToEnvironment()` and `Server::mergeOptions()` wrappers; subclasses overriding these initialization hooks must migrate.
  - Separate request preparation, automatic `OPTIONS` handling and route resolution into dedicated pipeline middleware.
  - Inject the route resolver and router directly into request-preparation middleware instead of passing facade callbacks.
  - Move access-check registration into `AccessCheckRunner` and execute checks directly from pipeline middleware; subclasses overriding `Server::checkAccess()` must migrate.
  - Decouple route resolution, automatic `OPTIONS` responses and content negotiation from the `Server` facade; subclasses overriding those protected hooks must migrate.
  - Dispatch resolved routes through `ControllerDispatcherInterface`; subclasses overriding `Server::realizeResolvedRoute()` must migrate.
  - Inject conditional request evaluation directly into pipeline middleware; subclasses overriding `Server::isNotModifiedRequest()`, `Server::matchesIfNoneMatch()`, `Server::getRequestHeaderValue()` or `Server::parseHttpDate()` must migrate.
  - Finalize successful responses through injected response components instead of facade callbacks; remove `Server::setResponseBody()` and stop calling `Server::log()`, `Server::getResponseStatusCode()` and `Server::notifyResponseObservers()` overrides on the success path.
  - Register PHP error and shutdown callbacks directly on `PhpErrorHandler`; remove the redundant `Server::handleError()` and `Server::handleFatalError()` wrappers. Subclasses overriding `Server::handleException()`, `Server::sendError()`, `Server::handleError()`, `Server::handleFatalError()`, `Server::notifyResponseObservers()` or `Server::log()` must migrate.
  - Remove the external terminal callback from `ServerKernel::handle()`; request behavior must be expressed as middleware in the kernel pipeline.
  - Return prepared responses from the request kernel and emit them only at the `Server` facade; fatal shutdown responses use the same emitter.
  - Allow custom request middleware to wrap the built-in pipeline through `Server::addMiddleware()`.
  - Register response observers independently with `Server::addResponseObserver()`; access checks implementing the legacy observer interface remain auto-registered.
  - Notify response observers in a dedicated outer middleware after successful or handled-error response preparation.
  - Centralize error response formatting and content negotiation in `ErrorResponder` for pipeline and PHP shutdown errors.
  - Rename `SuccessResponder::sendResponse()` and `ErrorResponder::sendError()` to `prepareResponse()` and `prepareError()`; callers must emit the prepared HTTP response separately.

- Features
  - Controllers can set response status and headers; explicitly selected statuses are retained for empty results.
  - Add `HEAD` fallback, automatic `OPTIONS`, `405 Allow` responses and body suppression for bodyless response semantics.
  - Generate OpenAPI 3.1 documents from registered routes, with route parameters, operation metadata and reusable components.
  - Add JSON request body parsing, content-type checks and declarative field validation with structured `422` errors.
  - Add controller helpers for ETag, Last-Modified and Cache-Control headers, plus automatic conditional GET/HEAD responses with `304`.

- Fixes
  - Restore default and `Accept`-header content negotiation, including quality values, wildcards, and format extensions in request paths (was missing in 0.6.0).
  - Import missing HTTP request variables from `$_SERVER` into the environment for SAPI compatibility (was missing in 0.6.0).

## 0.6.0 (2026-12-09)

- System
  - Require PHP 8.5 and update development dependencies.
  - Update CeusMedia Common, Router and Cache to their PHP 8.5-compatible releases.

## 0.5.0 (2026-11-02)

- System
  - Require PHP 8.3 (dropped support for PHP < 8.3).
  - Upgrade to CeusMedia::Common 1.1.x.
  - Upgrade to CeusMedia::Router 0.6.x.
  - Upgrade to CeusMedia::Cache 0.7.x (development only).
  - Upgrade to PHPStan 2.x and PHPUnit 10.

- Security
  - Errors never show details (message, file, line) to clients; they are logged. Option `exposeErrors` for development.
  - Notices, warnings and deprecations are logged and no longer stop the request; other PHP errors become exceptions.
  - All throwables (also `Error`, `TypeError`) are answered, not only exceptions.
  - Errors and denied access are sent in the negotiated format (e.g. `{"error":{"status":401,"message":"Access denied"}}`) instead of HTML, without `exit`.
  - AccessCheck\Auth: no hard-coded token anymore; accepted tokens via option `tokens` (no tokens: access denied), `Bearer` scheme, constant-time comparison.
  - AccessCheck\User: passwords from `password_hash()` (plain text still works, logged as deprecated); same message for every failure; access denied if the users file is missing (was granted).
  - AccessCheck\IP: IPv6 and networks (CIDR) for whitelist and blacklist; blacklist is applied now; client IP respects trusted proxies (CeusMedia/Common `Request::setTrustedProxies()`); IP no longer echoed in the message; empty whitelist means everybody (minus blacklist).

- Features
  - Access checks as objects: `Server::addAccessCheck( AccessCheckInterface )`, results via `AccessResult::allow()` / `deny( status, message, headers )`. `registerAccessCheck()` still works (deprecated).
  - `AccessCheck\RouteAccess`: roles of the route (Router) against roles of the client from an application `AuthenticatorInterface`; default roles for routes without own roles; route meta `public` opens a route. 401 if not authenticated, 403 if role missing.
  - `AccessCheck\RateLimit`: requests per client IP and group (route meta `rateLimit` or default group) in fixed windows, counters in any PSR-16 cache; 429 with `Retry-After`.
  - `AccessCheck\FailureLimit`: failed requests (default status 401, 403) per client IP and group (route meta `failureLimit`), denied with 429 and `Retry-After` until the period after the first failure is over; success does not reset.
  - `AccessCheck\ResponseObserverInterface`: access checks can observe the status of every response of a resolved route.
  - `AccessCheck\Origin`: CSRF protection for writing requests via `Sec-Fetch-Site` and `Origin`, optional allowed origins.
  - Option `responseHeaders` for every response incl. errors; `Server::SECURE_RESPONSE_HEADERS` with recommended values.
  - Error response body configurable: `Server::setErrorFormatter( ErrorFormatterInterface )`; default `ErrorFormatter` with optional texts by status.
  - `NULL` as result is answered with `204 No Content`.
  - Option `defaultMimeType` (default `application/json`): format for `Accept: */*` and requests without Accept header.
  - Client errors keep their status (exception code 4xx) and message; other exceptions become 500.

- Fixes
  - Format by extension works again: `/users.json` resolves the route `/users` and answers in JSON (also errors), before Accept header and `forceMimeType`. Paths matching a route as they are stay untouched.
  - Without option `forceMimeType` the format is negotiated by Accept header again (was: 500 on every request). With `forceMimeType`, no Accept header is needed.
  - Accept header: wildcards (`*/*`, `type/*`), qualities incl. `q=0` and parameters are respected; own parser, since the one of CeusMedia/Common drops types of the same length and quality. Without Accept header every format is acceptable.
  - No acceptable format: `406 Not Acceptable` instead of 500, negotiated before the controller is called. Forced MIME type of a disabled format: 500.
  - Runs on SAPIs without request variables in the environment, e.g. the built-in web server (`php -S`): missing ones are taken from `$_SERVER`.
  - Format HTML: objects not convertible to string in nested arrays cause a clean error response instead of a PHP error.

- Quality
  - Tests for access checks, error handling and format negotiation.
  - Reach PHPStan level max + strict rules with PHPStan 2.
  - Require psr/simple-cache directly.
  - Demo server uses the new access checks (Origin, RateLimit, FailureLimit, RouteAccess with a demo authenticator), hashed passwords and roles; JSON files are protected by `.htaccess`.


## 0.4

- System:
  - Upgrade to CeusMedia::Common 1.0.x.
  - Upgrade to CeusMedia::Router 0.5.x.
  - Upgrade to CeusMedia::Cache 0.6.x.
  - Migrate to PHP 8.1.
  - Revamp demos.

- Features
  - Allow raw data on post.
  - Add debug logging.
  - Allow environment of Hydrogen framework as context.

- Quality
  - Update code quality and reach PHPStan level max+strict.
  - Add first unit test.

- General
  - Moved config files for tools to own folder.
  - Update composer scripts.
  - Add examples in readme.
  - Update git ignore file.




## 0.3
- Code Quality
  - Update code style.
  - Add PHPStan.
  - Improve code strictness.
  - Improve code quality.
  - Improve support for PHPUnit.

- Server
  - Refactor server context setup.
  - Support access control headers.
  - Add CORS option on server.
  - Support raw post content.
  - Add access checks.
  - Prepare logging.
  - Improve error logging.
  - Use other source class for HTTP request handling.

- Demos
  - Update demos.
  - Update server demo.
  - Updated JS client demo.

- General
  - Update copyright year.
  - Update composer and make file.
  - Require PHP atleast 7.3.
  - Allow CeusMedia:Common to be dev-master.
  - Set stability to dev.


## 0.2.x
- 0.2.1: Add server context as resource pool.
- 0.2.2: Add register for external access checkers.
- 0.2.2: Add generell error handler.
- 0.2.2: Support additional request headers in client.

## 0.2
- Document link for server controller pagination discovery support.
- Set DocCreator documents path to project root.
- Add this changelog.
- Update PHP client demos README.
- Updated HTML header of PHP Browser client demo.
- Finish PHP CLI client demo.
- Add PHP client demo for CLI.
- Protected controller members.
- Improve header and exception handling in client.
- Improve HTML output on caucht HTTP error.
- Update PHP client demo.
- Fix bug in client.
- Update PHP client demo.
- Update server demo script.
- Update client.
- Moved server demo data.
- Add client demos of PHP.
- Add client.
- Handle exceptions and fatal error.
- Rename demo to Server demo.
- Updated demo.

## 0.1
- Add make file.
- Add PHPUnit file.
- Add DocCreator file.
- Extend .gitignore by doc folders.
- Add .gitignore.
- Finish simple demo.
- Extend formats and server by extension.
- Add demo.
- Set file permissions.
- Add server.
- Create composer.json.
- Initial commit.
