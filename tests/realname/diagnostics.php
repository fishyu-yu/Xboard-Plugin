<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Models\User;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Plugin\RealNameVerify\Support\{DiditClient, ProviderFailure, Responses, Settings, Verification, VerificationException};

realnameMigrate();
$checks = 0;
function diagnosticCheck(bool $test, string $message): void
{
    global $checks;
    if (!$test) throw new RuntimeException('FAIL: ' . $message);
    ++$checks;
}
function diagnosticFailure(callable $callback): VerificationException
{
    try { $callback(); } catch (VerificationException $error) { return $error; }
    throw new RuntimeException('Expected a classified failure');
}
function fakeProvider(callable $callback): void
{
    Http::swap(new Factory(app('events')));
    Http::preventStrayRequests();
    Http::fake($callback);
}
function safeFailure(VerificationException $error): array
{
    $response = Responses::error($error);
    $body = $response->getContent();
    foreach (['DO_NOT_LEAK', 'private-session', 'private.example', 'sk_live_fixture', 'private-document', 'Bearer private'] as $secret) {
        diagnosticCheck(!str_contains($body, $secret), 'no secrets or provider text in diagnostics: ' . $secret);
    }
    diagnosticCheck($response->getStatusCode() === 503, 'provider failures never become a panel-login 401/403');
    diagnosticCheck($error->getPrevious() === null, 'raw transport exception is not retained in public exception chain');
    return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
}

$workflow = '11111111-2222-3333-4444-555555555555';
$session = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$vendor = str_repeat('a', 64);
$settings = new Settings(['api_key' => 'sk_live_fixture_DO_NOT_LEAK', 'webhook_secret' => 'DO_NOT_LEAK', 'workflow_id' => $workflow, 'panel_url' => 'https://panel.example.test']);
$client = new DiditClient($settings);
$statuses = [
    200 => 'REALNAME_PROVIDER_UNEXPECTED_STATUS',
    302 => 'REALNAME_PROVIDER_REDIRECT_BLOCKED',
    400 => 'REALNAME_PROVIDER_BAD_REQUEST',
    401 => 'REALNAME_PROVIDER_AUTH_FAILED',
    402 => 'REALNAME_PROVIDER_PAYMENT_REQUIRED',
    403 => 'REALNAME_PROVIDER_FORBIDDEN',
    404 => 'REALNAME_PROVIDER_NOT_FOUND',
    405 => 'REALNAME_PROVIDER_METHOD_NOT_ALLOWED',
    409 => 'REALNAME_PROVIDER_CONFLICT',
    422 => 'REALNAME_PROVIDER_BAD_REQUEST',
    429 => 'REALNAME_PROVIDER_RATE_LIMITED',
    500 => 'REALNAME_PROVIDER_UNAVAILABLE',
    503 => 'REALNAME_PROVIDER_UNAVAILABLE',
];
foreach ($statuses as $status => $code) {
    foreach (['create_session', 'retrieve_decision'] as $operation) {
        if ($operation === 'retrieve_decision' && $status === 200) continue;
        $calls = 0;
        fakeProvider(function () use ($status, &$calls) {
            $calls++;
            return Http::response(['error' => 'DO_NOT_LEAK sk_live_fixture private-document', 'url' => 'https://private.example/private-session'], $status, ['Location' => 'https://private.example/steal']);
        });
        $error = diagnosticFailure(fn () => $operation === 'create_session'
            ? $client->createSession($vendor) : $client->retrieveDecision($session, $vendor, $workflow));
        $body = safeFailure($error);
        diagnosticCheck($error->errorCode === $code, 'HTTP code classification ' . $status);
        diagnosticCheck($body['diagnostics']['provider_http_status'] === $status, 'original upstream status survives wrapping');
        diagnosticCheck($body['diagnostics']['operation'] === $operation && $body['diagnostics']['api_version'] === 'v3', 'operation and API version are explicit');
        diagnosticCheck(str_contains($error->getMessage(), 'HTTP ' . $status), 'safe status appears in screenshot-readable text');
        diagnosticCheck($calls === 1, 'diagnostics do not retry or follow provider redirects');
    }
}

$psr = new PsrRequest('POST', 'https://private.example/private-session?token=DO_NOT_LEAK', ['x-api-key' => 'sk_live_fixture_DO_NOT_LEAK']);
$transport = [5 => 'DNS_FAILED', 6 => 'DNS_FAILED', 7 => 'CONNECTION_FAILED', 28 => 'TIMEOUT', 35 => 'TLS_FAILED', 60 => 'TLS_FAILED', 77 => 'TLS_FAILED', 56 => 'CONNECTION_FAILED'];
foreach ($transport as $errno => $suffix) {
    $calls = 0;
    fakeProvider(function () use (&$calls, $psr, $errno) {
        $calls++;
        $inner = new ConnectException('DO_NOT_LEAK Bearer private https://private.example/private-session', $psr, null, ['errno' => $errno, 'url' => 'https://private.example', 'private_key' => 'DO_NOT_LEAK']);
        throw new ConnectionException('DO_NOT_LEAK', 0, $inner);
    });
    $error = diagnosticFailure(fn () => $client->createSession($vendor));
    $body = safeFailure($error);
    diagnosticCheck($error->errorCode === 'REALNAME_PROVIDER_' . $suffix, 'typed transport classification ' . $errno);
    diagnosticCheck($body['diagnostics']['curl_errno'] === $errno && !isset($body['diagnostics']['provider_http_status']), 'network errno is not confused with an HTTP status');
    diagnosticCheck($calls === 1, 'transport failures do not retry creation');
}
$error = ProviderFailure::transport(new LogicException('sk_live_fixture DO_NOT_LEAK'), 'create_session');
$body = safeFailure($error);
diagnosticCheck($error->errorCode === 'REALNAME_PROVIDER_CLIENT_ERROR' && !isset($body['diagnostics']['curl_errno']), 'local request/client errors are not called DNS or timeout');
$error = ProviderFailure::transport(new ConnectionException('DO_NOT_LEAK'), 'retrieve_decision');
safeFailure($error);
diagnosticCheck($error->errorCode === 'REALNAME_PROVIDER_CONNECTION_FAILED', 'connection errors without curl context remain useful');
$error = ProviderFailure::transport(new RequestException('DO_NOT_LEAK', $psr, new PsrResponse(403, [], 'private-document')), 'retrieve_decision');
safeFailure($error);
diagnosticCheck($error->errorCode === 'REALNAME_PROVIDER_FORBIDDEN', 'Guzzle exceptions with a response preserve the safe HTTP classification');

// Exercise Laravel's real conversion of response-bearing Guzzle failures, not only helpers.
foreach ([['create_session', 201, 'REALNAME_PROVIDER_CONNECTION_FAILED'],
    ['retrieve_decision', 200, 'REALNAME_PROVIDER_CONNECTION_FAILED'],
    ['create_session', 401, 'REALNAME_PROVIDER_AUTH_FAILED'],
    ['retrieve_decision', 403, 'REALNAME_PROVIDER_FORBIDDEN']] as [$operation, $status, $code]) {
    $calls = 0;
    fakeProvider(function () use (&$calls, $psr, $status) {
        $calls++;
        throw new RequestException('DO_NOT_LEAK body receive failed', $psr,
            new PsrResponse($status, [], 'DO_NOT_LEAK private-document'), null, ['errno' => 56]);
    });
    $error = diagnosticFailure(fn () => $operation === 'create_session'
        ? $client->createSession($vendor) : $client->retrieveDecision($session, $vendor, $workflow));
    $body = safeFailure($error);
    diagnosticCheck($error->errorCode === $code, 'Laravel response-bearing transfer failure keeps the correct category');
    diagnosticCheck($body['diagnostics']['provider_http_status'] === $status && $body['diagnostics']['operation'] === $operation,
        'received headers retain only safe status/operation');
    diagnosticCheck($status < 300 ? ($body['diagnostics']['curl_errno'] ?? null) === 56 : !isset($body['diagnostics']['curl_errno']),
        'success-header transfer error preserves errno; stripped Laravel context never invents one');
    diagnosticCheck($calls === 1, 'response-body failure does not retry creation or retrieval');
}

fakeProvider(fn () => Http::response('DO_NOT_LEAK invalid JSON', 201));
$error = diagnosticFailure(fn () => $client->createSession($vendor));
$body = safeFailure($error);
diagnosticCheck($error->errorCode === 'REALNAME_INVALID_RESPONSE' && $body['diagnostics']['provider_http_status'] === 201, 'successful HTTP with invalid JSON is distinguished from failed transport');
$body = safeFailure(new VerificationException('静态安全信息', 503, 'REALNAME_TEST', [
    'operation' => 'create_session', 'category' => 'authentication', 'api_version' => 'v3', 'provider_http_status' => 401,
    'curl_errno' => 999999, 'api_key' => 'sk_live_fixture', 'body' => ['private-document'], 'url' => 'https://private.example', 'exception' => 'DO_NOT_LEAK',
]));
diagnosticCheck(array_keys($body['diagnostics']) === ['operation', 'category', 'api_version', 'provider_http_status'], 'hard diagnostic allowlist rejects unknown keys and errno values');

// Distinguish a post-create LOCAL encryption failure. Keep the attempt and do not retry billing.
$user = User::create(['id' => 1]);
(new Verification($settings))->setRequired($user->id, true, '测试要求实名');
$calls = 0;
fakeProvider(function ($request) use (&$calls, $session, $workflow) {
    $calls++;
    return Http::response(['session_id' => $session, 'vendor_data' => $request['vendor_data'], 'workflow_id' => $workflow,
        'url' => 'https://verify.didit.me/session/private-session', 'status' => 'Not Started'], 201);
});
$encrypter = app('encrypter');
Crypt::swap(new class { public function encryptString($value) { throw new RuntimeException('DO_NOT_LEAK existing APP_KEY'); } });
try { $error = diagnosticFailure(fn () => (new Verification($settings))->start($user, true)); }
finally { Crypt::swap($encrypter); }
$body = safeFailure($error);
$row = DB::table(Verification::TABLE)->where('user_id', 1)->first();
diagnosticCheck($error->errorCode === 'REALNAME_ENCRYPTION_FAILED' && $body['diagnostics']['operation'] === 'encrypt_session', 'encryption has its own non-provider diagnosis');
diagnosticCheck($calls === 1 && (int) $row->attempts === 1 && $row->session_id === null && $row->verified_at === null, 'encryption failure is fail-closed, consumes one attempt, and never retries');
diagnosticCheck(str_contains($error->getMessage(), '不要重新生成 APP_KEY'), 'encryption guidance never tells an operator to rotate an existing key');

// A failed decision fetch must not renew confirmation time or silently change approval policy.
$approved = User::create(['id' => 2]);
$checkedAt = time() - 60;
DB::table(Verification::TABLE)->insert(['user_id' => 2, 'verification_required' => true, 'session_id' => 'bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee', 'vendor_data' => $vendor,
    'workflow_id' => $workflow, 'status' => 'Approved', 'verified_at' => $checkedAt, 'last_checked_at' => $checkedAt,
    'created_at' => $checkedAt, 'updated_at' => $checkedAt]);
fakeProvider(fn () => Http::response(['error' => 'DO_NOT_LEAK'], 401));
$error = diagnosticFailure(fn () => (new Verification($settings))->refresh($approved, true));
safeFailure($error);
$row = DB::table(Verification::TABLE)->where('user_id', 2)->first();
diagnosticCheck($error->diagnostics()['operation'] === 'retrieve_decision' && (int) $row->last_checked_at === $checkedAt, 'diagnostic failure never advances approval freshness');
diagnosticCheck((int) $row->last_refresh_attempt_at > 0, 'failed classified refresh still commits its existing cooldown');
echo $checks . ' diagnostic/redaction checks passed.' . PHP_EOL;
