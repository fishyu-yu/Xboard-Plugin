<?php

declare(strict_types=1);

use App\Models\Plugin;
use App\Models\Server;
use App\Services\Plugin\PluginManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;

$sqlitePrefix = '';
require __DIR__ . '/support/whale_xboard.php';
$loader->setPsr4('Plugin\\', ["$dir/plugins"]);
config(['app.key' => 'test-only', 'v2board.secure_path' => 'admin/test']);
foreach (['2025_01_05_131425_create_v2_server_table', '2025_07_13_224539_add_column_rate_time_ranges_to_v2_server_table',
    '2026_03_28_161536_add_traffic_fields_to_servers', '2026_04_11_000001_add_machine_support'] as $migration) {
    (require "$source/database/migrations/$migration.php")->up();
}
$old = getenv('SNELL_PREVIOUS_DIST') ?: dirname($archive);
$manager = new PluginManager();
$upload = static fn ($file) => $manager->upload(new UploadedFile($file, basename($file), test: true));
foreach (['snell_manager' => 'SnellManager-1.0.0.zip', 'surge_vless' => 'SurgeVless-1.2.0.zip'] as $code => $file) {
    must($upload("$old/$file") && $manager->install($code) && $manager->enable($code), "install $file");
}
$before = Plugin::pluck('id', 'code')->all();
$tables = Schema::getTableListing();
$node = new Server();
\Plugin\SnellManager\Nodes::store($node, ['name' => 'Legacy', 'enabled' => true, 'show' => true, 'rate' => 1,
    'group_ids' => ['8'], 'tags' => ['legacy'], 'host' => 'old.example.test', 'port' => '443', 'server_port' => 443, 'u' => 12, 'd' => 13]);
must($upload(dirname($archive) . '/SnellVless-2.1.0.zip') && $upload($archive), 'upgrade both existing installations');
must(Plugin::pluck('id', 'code')->all() === $before && $tables === Schema::getTableListing(), 'no duplicate plugin or migration');
must(Plugin::whereCode('surge_vless')->value('version') === '2.1.0' && Plugin::whereCode('snell_manager')->value('version') === '1.2.0', 'both version records updated');
$updated = $node->fresh();
must($updated->code === $node->code && !$updated->enabled && !$updated->show && $updated->group_ids === []
    && $updated->u === 12 && $updated->d === 13 && json_decode($updated->getRawOriginal('protocol_settings'), true)['paused_groups'] === ['8'],
    'upgrade preserves ID, code, usage and paused group permissions');
$installed = $manager->getUserPluginPath('surge_vless');
must(is_file($installed . '/MetaProtocol.php') && str_contains(file_get_contents($installed . '/config.json'), 'SnellVless'), 'new exporter files and display name');
echo "PASS old SnellManager + SurgeVless ZIP upgrade, versions, retained row IDs, paused groups and usage\n";
