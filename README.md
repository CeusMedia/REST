# CeusMedia/REST

![Branch](https://img.shields.io/badge/Branch-0.6.x-blue?style=flat-square)
![Release](https://img.shields.io/badge/Release-0.6.2-blue?style=flat-square)
![PHP version](https://img.shields.io/badge/PHP-%5E8.5-blue?style=flat-square&color=777BB4)
![PHPStan level](https://img.shields.io/badge/PHPStan_level-max+strict-darkgreen?style=flat-square)
![License](https://img.shields.io/badge/License-GPL--3.0+-lightgrey?style=flat-square)

**Lightweight RESTful HTTP server and client for PHP.**

Define your routes in JSON, write plain controller classes that return data, and let the server
take care of routing, content negotiation, access control and safe error responses.
The client talks to any REST API via cURL and decodes the answer for you.

---

## Contents

- [Features](#features)
- [Installation](#installation)
- [Quick start](#quick-start)
- [Server](#server)
  - [Routes](#routes)
  - [Controllers](#controllers)
  - [Conditional caching](#conditional-caching)
  - [Response formats](#response-formats)
  - [Options](#options)
  - [Access checks](#access-checks)
  - [Error handling](#error-handling)
- [Client](#client)
- [Development](#development)
- [License](#license)

---

## Features

| | |
|---|---|
| 🧭 **Routing** | Routes from JSON files or folders via [CeusMedia/Router](https://github.com/CeusMedia/Router), with path arguments, roles and meta information |
| 🔁 **Content negotiation** | Answers in JSON, HTML, PHP (serialized) or XML, chosen by the `Accept` header – or forced |
| 🔐 **Access checks** | Pluggable checks: route roles, rate limits, brute-force protection, CSRF/origin check, IP filter, tokens, Basic auth |
| 🛡️ **Safe errors** | No stack traces or internals sent to clients; errors are logged and answered in the negotiated format |
| 🧩 **Configurable error bodies** | Own error structure or translated messages via an error formatter |
| 📄 **Pagination** | `Link` headers (`FIRST`, `PREV`, `NEXT`, `LAST`) from controllers with one call |
| ♻️ **Conditional caching** | `ETag` and `Last-Modified` validators with automatic `304 Not Modified` responses |
| 🌐 **CORS & security headers** | Configurable CORS headers, recommended security headers as a constant |
| 🔌 **Framework ready** | Runs standalone or with an environment of the Hydrogen framework as controller context |
| 📡 **Client** | cURL based client with `GET`, `POST`, `PUT`, `DELETE`, Basic auth, custom headers and logging |

---

## Installation

```bash
composer require ceus-media/rest
```

**Requirements:** PHP 8.5+, extensions `curl` and `ctype`.
Dependencies: `ceus-media/common`, `ceus-media/router`, `psr/simple-cache`.

---

## Quick start

**`routes.json`**

```json
[
	{"pattern": "/users",         "method": "GET",  "controller": "Controller_User", "action": "index"},
	{"pattern": "/users/:userId", "method": "GET",  "controller": "Controller_User", "action": "read"},
	{"pattern": "/users",         "method": "POST", "controller": "Controller_User", "action": "create"}
]
```

**`Controller_User.php`**

```php
use CeusMedia\REST\Server\Controller;

class Controller_User extends Controller
{
	public function index(): array
	{
		return [['id' => 1, 'name' => 'Alice'], ['id' => 2, 'name' => 'Bob']];
	}

	public function read( string $userId ): array
	{
		if( '1' !== $userId )
			throw new OutOfRangeException( 'User not found' );		//  → 404
		return ['id' => 1, 'name' => 'Alice'];
	}

	public function create(): array
	{
		$data	= $this->resources->getRequest()->getAllFromSource( 'POST' );
		return ['id' => 3] + $data;
	}
}
```

**`index.php`**

```php
use CeusMedia\REST\Server;
use CeusMedia\Router\Registry\Source\JsonFile;

require 'vendor/autoload.php';

$server	= new Server( ['forceMimeType' => 'application/json'] );
$server->addRouterRegistrySource( new JsonFile( 'routes.json' ) );
$server->handleRequest();
```

```bash
$ curl https://api.example.org/users/1
{"id":1,"name":"Alice"}
```

---

## Server

### Routes

Routes are managed by [CeusMedia/Router](https://github.com/CeusMedia/Router). Add them as a source …

```php
//  one file …
$server->addRouterRegistrySource( new Router\Registry\Source\JsonFile( 'routes.json' ) );

//  … or a folder of files
$server->addRouterRegistrySource( new Router\Registry\Source\JsonFolder( 'routes/' ) );
```

… or by option: `['routesFile' => 'routes.json']` or `['routesFolder' => 'routes/']`.

Several sources are not combined: routes are loaded from the first source having data, following ones are ignored.
To split routes into several files, use a folder. To add single routes, use `$server->getRouter()->addRoute( $route )`.

Each route maps a `pattern` and HTTP `method` to a `controller` class and `action` method.
Path arguments like `:userId` are passed to the action as parameters.
Routes may also declare `roles` and `meta` information, used by the [access checks](#access-checks).

#### Middleware

Add custom request processing without subclassing `Server`. Middleware wraps the built-in pipeline;
instances run in registration order, and their code after `$next()` runs after the built-in response is prepared.
Exceptions from custom middleware use the same error handling as the rest of the request:

```php
use CeusMedia\REST\Server\Pipeline\MiddlewareInterface;
use CeusMedia\REST\Server\Pipeline\RequestContext;

$server->addMiddleware( new class implements MiddlewareInterface {
	public function process( RequestContext $requestContext, callable $next ): void
	{
		$next( $requestContext );
		$requestContext->response->addHeaderPair( 'X-Processed-By', 'api', TRUE );
	}
} );
```

The built-in stages run in this order. Custom middleware wraps the whole built-in pipeline; it is not inserted between its stages. Requests travel down the graph, and middleware resumes in reverse order after `$next()` returns.

```mermaid
flowchart TD
    Request[Incoming request] --> Observer[ResponseObserverMiddleware]
    Observer --> Errors[ErrorHandlingMiddleware]
    Errors --> Custom[Custom middleware<br/>in registration order]
    Custom --> Unrouted[UnroutedAccessCheckMiddleware<br/>checks 404, 405, 501 and OPTIONS afterwards]
    Unrouted --> Method[MethodSupportMiddleware<br/>501 for unknown methods]
    Method --> Preparation[Request preparation]
    Preparation --> Options{Automatic OPTIONS response?}
    Options -- yes --> OptionsResponse[Prepare OPTIONS response]
    Options -- no --> Routing[Resolve route]
    Routing --> Access[AccessCheckMiddleware]
    Access -- allowed --> Negotiation[ContentNegotiationMiddleware]
    Negotiation --> Dispatch[ControllerDispatchMiddleware]
    Dispatch --> Conditional[ConditionalRequestMiddleware]
    Conditional --> Success[Prepare success response]
    Access -- denied --> ErrorResponse[Prepare error response]
    Errors -. catches exceptions from downstream stages .-> ErrorResponse
    OptionsResponse --> Response[Prepared response]
    Success --> Response
    ErrorResponse --> Response
```

#### OpenAPI

Generate an OpenAPI 3.1 document from the registered routes. Path arguments are converted to required OpenAPI path parameters; add an `openapi` Operation Object under route `meta` for details such as summaries, schemas and documented responses:

```json
{
	"pattern": "/users/:userId",
	"method": "GET",
	"controller": "Controller_User",
	"action": "read",
	"meta": {
		"openapi": {
			"summary": "Get a user",
			"operationId": "getUser",
			"tags": ["Users"],
			"responses": {
				"200": {"description": "The user"},
				"404": {"description": "User not found"}
			}
		}
	}
}
```

```php
$document = $server->getOpenApiDocument(
	['title' => 'Users API', 'version' => '1.0.0'],
	[['url' => 'https://api.example.org']],
	['schemas' => ['User' => ['type' => 'object']]]
);
$json = json_encode( $document, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR );
```

`info.title` and `info.version` are required. The third argument supplies OpenAPI `components` such as reusable schemas and security schemes; add operation-level `security` in `meta.openapi` as needed. Application roles are not translated automatically because their authentication scheme is application-specific. The document includes the server's implicit `HEAD` and `OPTIONS` behavior; optional trailing route arguments are represented as separate paths. Routes resolving to the same OpenAPI path and method, or duplicate `operationId` values, are rejected because they would make the specification ambiguous or invalid.

### Controllers

Controllers receive the server context (request, response, router, resources) in their constructor.
Extending `CeusMedia\REST\Server\Controller` gives access to it via `$this->resources`.

| Return value of an action | Response |
|---|---|
| array, object, scalar | Controller-selected status (default `200 OK`), body in negotiated format |
| `NULL` | `204 No Content`, unless the controller set another status |
| throws `OutOfRangeException` | `404 Not Found` with its message |
| throws exception with code `4xx` | that status with its message (not for exceptions of installed packages, see [Error handling](#error-handling)) |
| throws `NotFound` | `404 Not Found` with its message |
| throws `Access` | `403 Forbidden` with its message |
| throws `Validation` | `422 Unprocessable Entity` with its message and errors as `fields` |
| throws anything else | `500 Internal Server Error`, generic message, details logged |

`NotFound`, `Access` and `Validation` are exceptions of CeusMedia/Common (`CeusMedia\Common\Exception\…`). A code `4xx` or `5xx` takes precedence, e.g. `new Access( 'Please log in', 401 )`. Thrown within an installed package without such a code, they are internal errors (`500`).

Controllers extending `CeusMedia\REST\Server\Controller` can set a status and headers before returning:

```php
$this->setResponseStatus( 201 );
$this->setResponseHeader( 'Location', '/users/42' );
return ['id' => 42];
```

Use `addResponseHeader()` to append a repeatable header such as `Link`. If no explicit `HEAD` route exists, `HEAD` uses the matching `GET` route and sends no body. A method mismatch on a known route returns `405 Method Not Allowed` with `Allow`; an `OPTIONS` request without an explicit route returns `204 No Content` with the allowed methods. Response bodies are suppressed for `HEAD`, `1xx`, `204`, `205` and `304`.

#### Conditional caching

Set response validators to enable conditional `GET`/`HEAD` requests, and choose a cache policy explicitly:

```php
public function read(): array
{
	$this->setResponseETag( 'user-42-v3' )
		->setResponseLastModified( new \DateTimeImmutable( '2026-12-01T12:00:00+00:00' ) )
		->setResponseCacheControl( 'private, max-age=60' );
	return ['id' => 42, 'name' => 'Alice'];
}
```

`setResponseETag()` takes the opaque tag without quotes and adds them; pass `TRUE` as its second argument for a weak tag. If the format is negotiated by the `Accept` header, the server appends it to the tag (`"user-42-v3-json"`), since JSON and HTML of the same URL are different representations; with a path extension or `forceMimeType` the tag is sent as given. Consider this suffix if a controller compares `If-Match` on its own. The server compares `If-None-Match` using weak comparison (including tag lists and `*`) and, only when that header is absent, falls back to `If-Modified-Since`. A matching validator changes a `200` response to `304 Not Modified`, retains the validators and cache headers, and omits the body. The controller still runs so authorization and representation-specific logic are not bypassed. Cache policy is never enabled automatically; choose `Cache-Control` deliberately, especially for personalized responses. Use `Server::SECURE_RESPONSE_HEADERS` to apply `Cache-Control: no-store` to every response.

#### JSON requests and input validation

Controllers extending `CeusMedia\REST\Server\Controller` can decode JSON request bodies and validate the resulting fields with reusable rules:

```php
public function create(): array
{
	$input	= $this->getJsonBody();
	$data	= $this->validateInput( $input, [
		'name' => ['required' => TRUE, 'type' => 'string', 'min' => 2, 'max' => 80],
		'email' => ['required' => TRUE, 'type' => 'email'],
		'age' => ['type' => 'integer', 'min' => 18],
		'role' => ['values' => ['reader', 'editor']],
	] );
	return ['id' => 42, 'name' => $data['name']];
}
```

`validateInput()` returns only fields having a rule, so additional fields like `isAdmin` cannot slip into your data; always use its result instead of the raw input. Give a field an empty rule list (`'comment' => []`) to accept it without validation. Contents of `array` fields are not validated.

`getJsonBody()` accepts `application/json` and structured `application/*+json` media types, including parameters such as `charset=utf-8`; malformed JSON, a missing required body, and unsupported media types produce `400`, `400`, and `415` respectively. Pass `FALSE` to allow an empty body. The top-level JSON value must be an object or array. Supported validation rules are `required`, `type` (`string`, `integer`, `number`, `boolean`, `array`, or `email`), `min`, `max`, and strict `values`; `min`/`max` measure numeric values, Unicode string length, or array item count. `required` rejects missing, `null`, blank-string, and empty-array values; missing or `null` optional fields are ignored. Invalid fields throw `ValidationException` and return `422` with stable field messages:

The exception class is `CeusMedia\REST\Server\Validation\ValidationException`, derived from `CeusMedia\Common\Exception\Validation`.

```json
{"error":{"status":422,"message":"Validation failed","fields":{"name":["This field is required."]}}}
```

Shared objects like database connections can be registered on the server and read in controllers:

```php
$server->setResource( 'database', $pdo );
//  in a controller:
$pdo	= $this->resources->get( 'database' );
```

**Pagination** – let clients discover other pages via `Link` headers:

```php
$this->decoratePagination( $total, $limit, $page, $request->getAllFromSource( 'GET' ) );
```

### Response formats

The format is negotiated from the request's `Accept` header against the enabled formats,
respecting qualities (`;q=0.5`) and wildcards (`application/*`, `*/*`):

| Format | MIME type | Default |
|---|---|:---:|
| JSON | `application/json` | ✅ |
| HTML | `text/html` | ✅ |
| PHP  | `application/x-php` (serialized) | ✅ |
| XML  | `application/xml` | ❌ |

```php
$server	= new Server( [
	'formats'			=> ['XML' => TRUE, 'PHP' => FALSE],	//  enable / disable formats
	'defaultMimeType'	=> 'application/json',				//  for */* and requests without Accept (default)
	'forceMimeType'		=> 'application/json',				//  ignore Accept, always answer JSON
] );
```

If no enabled format is acceptable, the server answers `406 Not Acceptable` – before the controller is called.

A format can also be requested by extension: `/users.json`, `/users.html`, `/users.php`, `/users.xml` resolve the route `/users`
and answer in this format, regardless of `Accept` header and `forceMimeType`.
Paths matching a route by themselves (e.g. a route `/files/report.json`) are not affected.

Responses negotiated by `Accept` carry `Vary: Accept`, so caches keep the formats of a URL apart. It is added to `Vary` values set by a controller
and omitted if the format is chosen by extension or `forceMimeType`.

Format HTML escapes everything, since data may contain user input. To send finished HTML, mark it explicitly – and escape user input within:

```php
use CeusMedia\REST\Server\Format\RawHtml;

return new RawHtml( '<h1>'.htmlspecialchars( $user->name ).'</h1>' );
```

Objects of `CeusMedia\Common\UI\HTML\Tag` are sent as HTML, too. Other formats send `RawHtml` as string.

In formats JSON, PHP and XML, objects returned by a controller are sent with their public properties or the result of `jsonSerialize()` only. In format PHP they arrive as arrays, not as instances of their class.

Format XML wraps data in the element `response`. Keys become elements; entries of lists and keys being no valid element names become `item`, the latter with attribute `key`. `NULL` is sent as `xsi:nil="true"`:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<response xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><users><item><name>Eve</name><mail xsi:nil="true"/></item></users></response>
```

Own formats implement `Server\Format\FormatInterface` and are enabled with their fully qualified class name (starting with `\`).

### Options

| Option | Default | Description |
|---|---|---|
| `forceMimeType` | `NULL` | Always answer in this MIME type |
| `defaultMimeType` | `application/json` | Format for `Accept: */*` and requests without `Accept` header |
| `formats` | HTML, JSON, PHP | Enabled response formats |
| `routesFile` / `routesFolder` | `NULL` | Load routes from JSON file or folder. The folder is ignored, if the file exists |
| `accessControl` | no origin | CORS headers, see below |
| `responseHeaders` | `[]` | Headers for every response, e.g. `Server::SECURE_RESPONSE_HEADERS` |
| `exposeErrors` | `FALSE` | Show messages of internal errors (5xx) and of installed packages – **development only** |
| `classContext` | `Server\Context` | Context class handed to controllers, e.g. a Hydrogen environment |

**CORS:** By default, browsers do not let scripts of other websites read responses. Allow origins by option `accessControl`:

```php
$server	= new Server( ['accessControl' => [
	'allowOrigin'	=> ['https://app.example.org', 'https://admin.example.org'],
] ] );
```

`allowOrigin` is an origin, a list of origins or `*`. Use `*` for public data only: any website can then read whatever a visitor's browser can reach without login, e.g. an API within a company network. `allowMethods` (default `GET,POST,PUT,PATCH,DELETE,OPTIONS`) and `allowHeaders` (default `authorization,content-type`) are strings or lists, too. CORS is no access protection: requests are still executed, see [Access checks](#access-checks).

`Server::SECURE_RESPONSE_HEADERS` contains recommended values for APIs with personal data:
`Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, `X-Frame-Options: DENY`.

### Access checks

Access checks run in order of registration after the route is resolved and before the controller is called.
The first denial ends the request.

This graph shows the order used in the example below; add, remove, or reorder checks with `addAccessCheck()` as needed:

```mermaid
flowchart TD
    Route[Route resolved] --> Origin{Origin check}
    Origin -- allow --> RateLimit{RateLimit check}
    Origin -- deny --> Denied403[403 response]
    RateLimit -- allow --> FailureLimit{FailureLimit check}
    RateLimit -- deny --> Denied429a[429 response]
    FailureLimit -- allow --> RouteAccess{RouteAccess role check}
    FailureLimit -- deny --> Denied429b[429 response]
    RouteAccess -- allow --> Controller[Controller runs]
    RouteAccess -- deny --> DeniedAuth[401 or 403 response]
```

```php
use CeusMedia\REST\Server;
use CeusMedia\REST\Server\AccessCheck;
use CeusMedia\Router;

$server	= new Server( [
	'forceMimeType'		=> 'application/json',
	'responseHeaders'	=> Server::SECURE_RESPONSE_HEADERS,
] );
$server->addRouterRegistrySource( new Router\Registry\Source\JsonFile( 'routes.json' ) );

//  CSRF protection for writing requests (Sec-Fetch-Site / Origin)
$server->addAccessCheck( new AccessCheck\Origin() );

//  10 requests per minute on "auth" routes, 600 per minute on all others
$server->addAccessCheck( new AccessCheck\RateLimit( $psr16Cache, ['auth' => [10, 60], 'api' => [600, 60]], 'api' ) );

//  max. 20 failed requests (401, 403) per IP within 15 minutes on routes with meta "failureLimit": "auth"
$server->addAccessCheck( new AccessCheck\FailureLimit( new AccessCheck\RedisFailureStore( $redis ), ['auth' => [20, 900]] ) );

//  roles of the route against roles of the client; routes without own roles need "user"
$server->addAccessCheck( new AccessCheck\RouteAccess( $authenticator, ['user'] ) );

$server->handleRequest();
```

For Redis-backed rate limits, use `AccessCheck\RedisRateLimitCache` (requires the PHP Redis extension and `composer require ceus-media/cache`).
Its Lua-backed increment and TTL update are atomic across workers and hosts; other PSR-16 caches use a local file lock, shared by all processes of the same system user. If locking is not possible, requests are still counted and a warning is logged, but concurrent requests may exceed the limit.
```php
$rateLimitCache = new AccessCheck\RedisRateLimitCache( 'localhost:6379', 'rest@0' );
$server->addAccessCheck( new AccessCheck\RateLimit( $rateLimitCache, ['api' => [600, 60]], 'api' ) );
```

Routes declare roles and meta information:

```json
[
	{"pattern": "/login", "method": "POST", "controller": "Controller_Auth", "action": "login",
	 "meta": {"public": true, "rateLimit": "auth", "failureLimit": "auth"}},
	{"pattern": "/users", "method": "GET", "controller": "Controller_User", "action": "index",
	 "roles": ["admin"]}
]
```

| Check | Purpose | Denies with |
|---|---|---|
| `Origin` | Blocks cross-site writing requests (CSRF); optional list of allowed origins | `403` |
| `RateLimit` | Requests per client IP and group in fixed windows, counters in any PSR-16 cache; also for requests without route | `429` + `Retry-After` |
| `FailureLimit` | Failed requests (default `401`, `403`) per client IP and group – slows down brute force | `429` + `Retry-After` |
| `RouteAccess` | Roles of the route against roles from your `AuthenticatorInterface`; meta `public` opens a route | `401` / `403` |

`RateLimit` and `FailureLimit` identify IPv6 clients by their `/64` network, since a client usually owns all addresses in it. Clients can have larger networks, too: for a stricter limit set the argument `ipv6PrefixLength`, e.g. `56` or `48`, but then more clients share a counter. IPv4 clients connected by a translator (NAT64) are identified by their IPv4 address, if it uses the well-known prefix `64:ff9b::/96`. Behind a translator with another prefix, set `ipv6PrefixLength` to `128`.

`FailureLimit` needs an atomic store to be safe: `RedisFailureStore` takes a connected `\Redis` client (PHP extension `redis`) and optionally a key prefix. Requests in progress count until their status is known, so concurrent requests cannot exceed the limit; therefore, more simultaneous requests of one IP than the limit allows are denied with `429` and `Retry-After: 1`, even if they would succeed. If a request dies by a fatal error, its attempt stays counted until the period is over. If Redis is not available, requests are answered with `500`.
A PSR-16 cache is accepted, too – even one using Redis –, but **does not stop concurrent attacks**, since failures are counted after the request. This applies to `RedisRateLimitCache`, too, which is made for `RateLimit` only; a warning is logged if it is used here. For other storages, implement `AccessCheck\FailureStoreInterface`.

Requests without route – unknown paths (`404`), methods not allowed (`405`), unknown methods (`501`) and automatic `OPTIONS` responses – are checked only by access checks implementing `Server\AccessCheck\UnroutedAccessCheckInterface`, like `RateLimit`.
There, they have the limit of the default group with an own counter, so CORS preflights do not use up the limit of the actual requests. Set another group by the argument `unroutedGroup`; without both, they are not limited.

`$authenticator` is your implementation of `Server\AccessCheck\AuthenticatorInterface`:

```php
class TokenAuthenticator implements Server\AccessCheck\AuthenticatorInterface
{
	public function getRoles( HttpRequest $request ): array
	{
		//  return the roles of the client, an empty list if not authenticated
	}
}
```

**Own checks** implement `AccessCheck\AccessCheckInterface` and return `AccessCheck\AccessResult::allow()` or
`AccessCheck\AccessResult::deny( $status, $message, $headers )`. To also see the status of every response
(like `FailureLimit` does), implement `AccessCheck\ResponseObserverInterface`; it is registered automatically
with the check. A standalone observer can implement `Server\Response\ResponseObserverInterface` and be registered
with `$server->addResponseObserver( $observer )` without running as an access check.

Access-control types are under `Server\AccessCheck`, including `AccessResult`, `AccessDeniedException`,
`AuthenticatorInterface` and `AbstractAccessCheck`.

<details>
<summary>Older checks: <code>Auth</code>, <code>User</code>, <code>IP</code></summary>

These are registered by class and method (deprecated way of registration, still supported):

```php
//  Bearer token
$server->registerAccessCheck( AccessCheck\Auth::class, 'perform', ['tokens' => ['secret-token']] );

//  HTTP Basic auth against a JSON file: {"name": {"password": "<password_hash()>", "enabled": true}}
$server->registerAccessCheck( AccessCheck\User::class, 'perform', ['filePath' => 'users.json'] );

//  IPv4 / IPv6 addresses and networks (CIDR)
$server->registerAccessCheck( AccessCheck\IP::class, 'perform', ['whitelist' => ['10.0.0.0/8'], 'blacklist' => []] );
```

</details>

### Error handling

Errors and denied requests are answered in the negotiated format with the same structure:

```json
{"error": {"status": 429, "message": "Too Many Requests"}}
```

- Internal errors (5xx) show a generic message; details go to the log. Use `exposeErrors` during development.
- Unknown HTTP methods like `PROPFIND` are answered with `501 Not Implemented` and are not logged.
- Client errors (4xx) show the message of the exception, if it was created by your application. Exceptions created within Composer's `vendor` folder, within packages linked from there (repositories of type `path`) or by `CeusMedia\REST\Client` keep their status, but show a generic message and are logged, since they may contain internal details like URLs of other services. If a package of yours has messages for clients, let its exceptions implement `Server\Response\PublicMessageInterface`. Mind that messages you copy into own exceptions are shown.
- Description and suggestion of exceptions of CeusMedia/Common (`setDescription()`, `setSuggestion()`) are logged with the exception, but never sent to clients.
- Notices, warnings and deprecations are logged and do not stop the request.
- Fatal errors are caught on shutdown and answered with `500`.
- Cache headers set by a controller are dropped if it throws, since they are meant for its result. Those of option `responseHeaders` are kept.

To change the structure or translate the texts, set an error formatter:

Use `CeusMedia\REST\Server\Response\ErrorFormatter` and
`CeusMedia\REST\Server\Response\ErrorFormatterInterface` to configure error formatting.

```php
//  texts by status
$server->setErrorFormatter( new Server\Response\ErrorFormatter( [401 => 'Bitte anmelden.', 500 => 'Interner Fehler.'] ) );

//  own structure: implement Server\Response\ErrorFormatterInterface
$server->setErrorFormatter( new class implements Server\Response\ErrorFormatterInterface {
	public function format( int $status, string $message, ?Throwable $exception = NULL ): array
	{
		return ['error' => ['code' => 'http'.$status, 'status' => $status, 'message' => $message]];
	}
} );
```

> **Note:** The message given to the formatter is safe to show (generic for 5xx and for exceptions of installed packages).
> The exception is for inspection only – its message may contain internal details.

---

## Client

```php
use CeusMedia\REST\Client;

$client	= new Client( 'https://api.example.org/' );
$client->expectFormat( 'JSON' );
$client->setBasicAuth( 'username', 'password' );
$client->addRequestHeader( 'X-Request-Id', 'abc123' );

try{
	$users	= $client->get( 'users', ['limit' => 10] );
	$user	= $client->post( 'users', ['name' => 'Carol'] );
	$client->put( 'users/3', ['name' => 'Caroline'] );
	$client->delete( 'users/3' );
}
catch( Client\RequestException | Client\ResponseException $e ){
	echo $e->getMessage();
}
```

| Method | Description |
|---|---|
| `get( $path, $parameters )` | `GET` with query parameters |
| `post( $path, $data )` | `POST` with form data (array/object) or raw body (string) |
| `put( $path, $data )` | `PUT` with form data |
| `delete( $path )` | `DELETE` |
| `expectFormat( $format )` | `JSON`, `HTML` or `PHP` – sets `Accept` and decodes the response; objects in `PHP` responses are not instantiated |
| `setBasicAuth( $user, $password )` | HTTP Basic authentication |
| `addRequestHeader( $key, $value )` | Additional request header |
| `setLogRequests( $file )` / `setLogErrors( $file )` | Log requests / errors to a file |

cURL options can be passed as second constructor argument: `new Client( $baseUri, [CURLOPT_TIMEOUT => 10] )`.

By default, connecting is limited to 10 seconds and a whole request to 60 seconds; a timeout throws `Client\RequestException` with code `28`.
Raise `CURLOPT_TIMEOUT` for long-running requests or set it to `0` for no limit.

---

## Development

```bash
composer dev:all            # syntax check, PHPStan and PHPUnit
composer dev:test-syntax    # PHP linter
composer dev:phpstan        # static analysis (level max + strict rules)
composer dev:phpunit        # unit tests
composer dev:doc            # API documentation
```

Demos for server and clients (PHP CLI, PHP browser, JavaScript) can be found in [`demo/`](demo/).
To try the demo server with PHP's built-in web server:

```bash
cd demo/Server && php -S localhost:8080 index.php
curl -u hans.testmann:myPassword http://localhost:8080/test
```

Changes are listed in the [CHANGELOG](CHANGELOG.md).

---

## License

[GPL-3.0](LICENSE) © Christian Würker, [ceusmedia.de](https://ceusmedia.de/)
