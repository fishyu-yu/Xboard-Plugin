<?php

declare(strict_types=1);

use App\Models\Server;
use Illuminate\Validation\ValidationException;
use Plugin\SnellManager\AdminBundle;

$post = static fn ($action, $data) => hit($native . $action, 'POST', $data, $headers);
$fields = [
    'id' => null, 'type' => 'snell', 'code' => 'example-hk', 'show' => true, 'enabled' => true,
    'name' => 'Native Snell', 'host' => 'native.example.test', 'port' => '10443', 'server_port' => '6161',
    'rate' => '1.2', 'transfer_enable' => 4096, 'rate_time_enable' => true,
    'rate_time_ranges' => [['start' => '00:00', 'end' => '23:59', 'rate' => '0.75']],
    'protocol_settings' => ['version' => 6, 'mode' => 'default'], 'group_ids' => ['8'], 'tags' => ['HK', 'Demo'],
];
must(hit($native . 'save', 'POST', $fields)->getStatusCode() === 403, 'no anonymous admin');
must($post('save', ['id' => $other->id] + $fields)->getStatusCode() === 409, 'protect other protocol');
foreach ([['machine_id' => 8], ['protocol_settings' => ['version' => 4]], ['group_ids' => ['999']], ['group_ids' => []]] as $change) {
    try {
        $post('save', $change + $fields);
        throw new RuntimeException('unsupported settings accepted');
    } catch (ValidationException) {}
}
must(body($post('save', $fields)) === true, 'native create');
$created = Server::where('code', 'snell-manager-example-hk')->firstOrFail();
$fields['id'] = $created->id;
must($created->group_ids === ['8'] && $created->getCurrentRate() === 0.75 && $created->transfer_enable === 4096, 'native multipliers and groups');
body($post('save', ['name' => 'Native edited'] + $fields));
must($created->fresh()->name === 'Native edited', 'native edit');
body($post('update', ['id' => $created->id, 'show' => 0]));
must(!$created->fresh()->show && $created->fresh()->enabled, 'native visibility');
body($post('copy', ['id' => $created->id]));
$copy = Server::latest('id')->first();
must($copy->id !== $created->id && $copy->code !== $created->code && !$copy->enabled && !$copy->show && !$copy->group_ids, 'copy starts paused');
$rows = array_column(body(hit($native . 'getNodes', headers: $headers)), null, 'id');
must($rows[$copy->id]['group_ids'] === ['8'] && $rows[$copy->id]['groups'][0]['name'] === 'Test', 'restore paused groups for admin only');
$created->update(['u' => 4096]);
must(App\Services\ServerService::getAvailableUsers($created->fresh())->isEmpty(), 'node quota pauses synchronization');
$created->update(['u' => 0]);
body($post('batchUpdate', ['ids' => [$created->id, $copy->id], 'enabled' => true]));
must($copy->fresh()->group_ids === ['8'], 'batch enable restores groups');
$mixIds = ['ids' => [$created->id, $other->id]];
body($post('batchUpdate', ['show' => false] + $mixIds));
must(!$other->fresh()->show && !$created->fresh()->show, 'mixed batch hide');
must($post('batchDelete', $mixIds)->getStatusCode() === 409 && $other->fresh() !== null, 'mixed delete fails atomically');
body($post('batchUpdate', ['show' => true] + $mixIds));
must($other->fresh()->show && $created->fresh()->show, 'mixed batch show');
body($post('batchUpdate', ['ids' => [$created->id, $copy->id], 'enabled' => false]));
must(!$created->fresh()->group_ids && !$copy->fresh()->group_ids, 'batch pause');
body($post('drop', ['id' => $copy->id]));
body($post('batchDelete', ['ids' => [$created->id]]));
must(!Server::find($created->id) && !Server::find($copy->id), 'native delete');
if ($form = getenv('SNELL_ADMIN_FORM')) {
    $submitted = json_decode(file_get_contents($form), true, flags: JSON_THROW_ON_ERROR);
    must(body($post('save', $submitted)) === true, 'browser payload accepted by native endpoint');
    $fromBrowser = Server::where('host', 'hk02.example.test')->firstOrFail();
    must($fromBrowser->enabled && $fromBrowser->show && $fromBrowser->group_ids === ['8'], 'browser form group and switches');
    body($post('update', ['id' => $fromBrowser->id, 'enabled' => false]));
    body($post('drop', ['id' => $fromBrowser->id]));
}
if ($bundle = getenv('SNELL_ADMIN_JS')) {
    $file = public_path(ltrim(AdminBundle::ENTRY, '/'));
    mkdir(dirname($file), 0755, true);
    $adminHtml = '<script type="module" crossorigin src="' . AdminBundle::ENTRY . '"></script>';
    $render = static fn () => (new AdminBundle())->handle(Illuminate\Http\Request::create('https://panel.test/admin/test'),
        static fn () => response($adminHtml, 200, ['Content-Type' => 'text/html']))->getContent();
    must($render() === $adminHtml && AdminBundle::adapt('different release') === null, 'stock fallback');
    copy($bundle, $file);
    must(str_contains($render(), AdminBundle::ROUTE), 'verified module attached');
    $router->middlewareGroup('web', [AdminBundle::class]);
    $response = $router->dispatch(Illuminate\Http\Request::create('https://panel.test' . AdminBundle::ROUTE));
    must($response->isOk() && str_contains($response->headers->get('Content-Type'), 'javascript'), 'installed admin module route');
    $js = $response->getContent();
    must(str_contains($js, 'label:"Snell"') && str_contains($js, '启用用户同步') && hash_file('sha256', $file) === hash_file('sha256', $bundle), 'native module without disk patch');
}
fwrite(STDOUT, "PASS native Snell create, edit, copy, visibility, mixed batches, paused groups and removal\n");
