<?php

declare(strict_types=1);

use App\Models\Plugin as StoredPlugin;
use App\Models\User;
use App\Services\Plugin\PluginManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

require __DIR__ . '/support/whale_xboard.php';

function issued(Response $r): array
{
    $auth = body($r)['auth_data'];
    $token = PersonalAccessToken::findToken(substr($auth, 7));
    return [['HTTP_AUTHORIZATION' => $auth], $token->id];
}

$code = 'whale_login_devices';
$metadata = 'whale_login_devices';
$list = 'v1/user/getActiveSession';
$remove = 'v1/user/removeActiveSession';
$login = 'v1/passport/auth/login';
$quick = 'v1/passport/auth/getQuickLoginUrl';
$oldUa = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';
$appUa = "$oldUa WhaleNetworkApp/1.0 (android)";
$credentials = ['email' => 'owner@example.test', 'password' => 'local-only password'];
$owner = app(App\Services\UserService::class)->createUser($credentials);
$owner->save();
$other = app(App\Services\UserService::class)->createUser(['email' => 'second@example.test']);
$other->save();
$legacy = $owner->createToken('legacy')->accessToken;
$foreign = $other->createToken('other account')->accessToken;
$expired = $owner->createToken('expired', ['*'], now()->subSecond());

$hostColumns = Schema::getColumnListing('personal_access_tokens');
$manager = new PluginManager();
must($manager->upload(new UploadedFile($archive, 'WhaleLoginDevices.zip', test: true)), 'official ZIP upload');
must($manager->install($code), 'official install runs migration');
must(Schema::hasTable($metadata) && Schema::getColumnListing('personal_access_tokens') === $hostColumns, 'own metadata table, no host columns changed');
issued(hit($login, 'POST', $credentials));
must(DB::table($metadata)->count() === 0, 'disable by default');
must($manager->enable($code), 'enable plugin');
[$native, $nativeId] = issued(hit($login, 'POST', $credentials, ['HTTP_USER_AGENT' => $appUa]));
$first = array_column(body(hit($list, headers: $native)), null, 'id');
must($first[$nativeId]['client_type'] === 'app' && $first[$nativeId]['ip'] === null, 'IP opt-in and App type');
must($first[$nativeId]['login_at'] === now()->getTimestamp() && $first[$nativeId]['created_at'] === now()->toISOString(), 'login time as Unix seconds and creation time in UTC');
must($first[$legacy->id]['client_type'] === 'unknown' && $first[$legacy->id]['ip'] === null && $first[$legacy->id]['login_at'] === null, 'no historical backfill');
must(!isset($first[$foreign->id]) && !isset($first[$expired->accessToken->id]), 'owner-only and explicit expiry');
fwrite(STDOUT, "PASS plugin upload/install/enable, default IP opt-out, and historic sessions\n");

StoredPlugin::where('code', $code)->update(['config' => '{"record_ip":true}']);
$wkWebView = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148';
[$web, $webId] = issued(hit($login, 'POST', $credentials, ['HTTP_USER_AGENT' => $wkWebView, 'HTTP_X_FORWARDED_FOR' => '203.0.113.99']));
[$legacyApp, $legacyAppId] = issued(hit($login, 'POST', $credentials, ['HTTP_USER_AGENT' => $oldUa]));
[$secondApp, $secondAppId] = issued(hit($login, 'POST', $credentials, [
    'HTTP_USER_AGENT' => $appUa, 'REMOTE_ADDR' => '10.0.0.7', 'HTTP_X_FORWARDED_FOR' => '2001:db8::6, 10.0.0.8',
]));
$ok = hit($list, headers: $secondApp + ['HTTP_USER_AGENT' => $wkWebView, 'REMOTE_ADDR' => '203.0.113.9']);
$rows = array_column(body($ok), null, 'id');
must($ok->headers->hasCacheControlDirective('no-store'), 'private caching');
must(array_keys($rows[$secondAppId]) === ['id', 'ip', 'ua', 'client_type', 'created_at', 'login_at', 'expires_at', 'is_current'], 'display field whitelist');
must($rows[$webId]['client_type'] === 'web' && $rows[$webId]['ip'] === '198.51.100.2', 'WKWebView and untrusted peer headers ignored');
must($rows[$legacyAppId]['client_type'] === 'unknown', 'ambiguous older App stays unknown');
must($rows[$secondAppId]['is_current'] && !$rows[$webId]['is_current'] && $rows[$secondAppId]['ip'] === '2001:db8::6', 'current bearer and trusted multi-hop IPv6');
must(hit($list)->getStatusCode() === 403, 'anonymous access denied');
must(hit($login, 'POST', array_replace($credentials, ['password' => 'invalid password']))->getStatusCode() === 400, 'native invalid login unchanged');
fwrite(STDOUT, "PASS WebView/App/unknown, trusted proxies, response scope, and current bearer\n");

[$reg, $regId] = issued(hit('v2/passport/auth/register', 'POST', [
    'email' => 'reg@example.test', 'password' => 'local registration password',
], ['HTTP_USER_AGENT' => $appUa]));
must(body(hit($list, headers: $reg))[0]['id'] === $regId && body(hit($list, headers: $reg))[0]['client_type'] === 'app', 'registration issued and recorded');
$url = body(hit($quick, 'POST', ['auth_data' => $native['HTTP_AUTHORIZATION'], 'redirect' => 'dashboard']));
parse_str(explode('?', $url, 2)[1], $verify);
[$redeemed, $redeemedId] = issued(hit('v2/passport/auth/token2Login', 'GET', ['verify' => $verify['verify']], ['HTTP_USER_AGENT' => $wkWebView]));
must(array_column(body(hit($list, headers: $redeemed)), null, 'id')[$redeemedId]['client_type'] === 'web', 'quick login redemption recorded');
must(hit($quick, 'POST', ['auth_data' => 'Bearer ' . $expired->plainTextToken])->getStatusCode() === 401, 'quick login rejects explicit expired token');
config(['sanctum.expiration' => 30]);
$oldGlobal = $owner->createToken('global expiration');
$oldGlobal->accessToken->forceFill(['created_at' => now()->subMinutes(30)])->save();
must(hit('v2/passport/auth/getQuickLoginUrl', 'POST', headers: ['HTTP_AUTHORIZATION' => 'Bearer ' . $oldGlobal->plainTextToken])->getStatusCode() === 401, 'quick login rejects global expiry');
must(!isset(array_column(body(hit($list, headers: $native)), null, 'id')[$oldGlobal->accessToken->id]), 'same global expiry in list');
config(['sanctum.expiration' => null]);
fwrite(STDOUT, "PASS native registration, quick login, and both expiration sources\n");

must(hit($remove, 'POST', ['session_id' => 'current'], $secondApp, User::findOrFail($owner->id))->getStatusCode() === 403, 'cookie session cannot revoke another bearer');
body(hit($remove, 'POST', ['session_id' => $foreign->id], $native));
must(PersonalAccessToken::find($foreign->id) !== null, 'explicit revoke cannot cross account');
body(hit($remove, 'POST', ['session_id' => 'current', 'id' => $nativeId], $secondApp));
must(PersonalAccessToken::find($secondAppId) === null && PersonalAccessToken::find($nativeId) !== null, 'current revocation only affects same bearer');
must(!DB::table($metadata)->where('token_id', $secondAppId)->exists(), 'revoke cascades only metadata');
StoredPlugin::where('code', $code)->update(['config' => '{"record_ip":false}']);
must(array_column(body(hit($list, headers: $web)), null, 'id')[$webId]['ip'] === null, 'turning off IP also hides stored IP');
must($manager->disable($code), 'disable');
$records = DB::table($metadata)->count();
issued(hit($login, 'POST', $credentials, ['HTTP_USER_AGENT' => $appUa]));
must(DB::table($metadata)->count() === $records, 'disable does not record even with retained route middleware');
must(!array_key_exists('client_type', body(hit($list, headers: $native))[0]), 'disable restores stock API');
$tokens = PersonalAccessToken::count();
must($manager->uninstall($code) && !Schema::hasTable($metadata), 'official uninstall removes plugin table');
must(PersonalAccessToken::count() === $tokens, 'uninstall preserves all user tokens');
fwrite(STDOUT, "PASS native owner-scoped revocation, metadata cascade, disable and uninstall\n");
