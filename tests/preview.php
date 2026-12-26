<?php

// Local demonstration only. It has no real subscription token, user or node data.
require __DIR__ . '/bootstrap.php';

$request = \Illuminate\Http\Request::createFromGlobals();
if ($request->getPathInfo() === '/subscription-page/clients.webmanifest') {
    (new \Plugin\SubscriptionPage\Controllers\ClientManifest())->show()->send();
    return;
}
// Render a realistic HTTPS address for visual previews only; no app is launched.
if ($request->query('preview_https') === '1') {
    $request->server->set('HTTPS', 'on');
    $request->server->set('SERVER_PORT', '443');
    $request->server->set('HTTP_HOST', 'sub.example.com');
    $request->headers->set('host', 'sub.example.com');
    $request->query->remove('preview_https');
}
$states = [
    'active' => [],
    'expired' => ['expired_at' => time() - 86400],
    'exhausted' => ['u' => 300 * 1073741824, 'd' => 0],
    'suspended' => ['banned' => true],
    'inactive' => ['plan_id' => null, 'transfer_enable' => 0, 'u' => 0, 'd' => 0],
    'lifetime' => ['expired_at' => null],
];
$state = $request->query('state', 'active');
$user = new FixtureUser($states[$state] ?? []);
if ($request->query('nodes') === 'snell') $user->servers[] = ['type' => 'snell', 'name' => '香港 03'];
if ($request->query('nodes') === 'missing') $user->serverLookupFails = true;
if ($request->query('nodes') === 'empty') $user->servers = [];
$response = subscriptionResponse($request, $user);
if ($response) {
    $response->send();
} else {
    // This marker simulates the host returning its original subscription after our hook.
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo "DEMO_ORIGINAL_SUBSCRIPTION\n";
}
