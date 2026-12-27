<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\Stash;
use Symfony\Component\Yaml\Yaml;

final class StashProtocol extends Stash
{
    protected function filterServersByVersion()
    {
        $this->allowedProtocols[] = 'snell';
        return parent::filterServersByVersion();
    }

    public function handle()
    {
        $response = parent::handle();
        if (!in_array('snell', array_column($this->servers, 'type'), true)) return $response;
        $template = str_replace('$app_name', admin_setting('app_name', 'XBoard'), subscribe_template('stash'));
        $config = YamlGroups::merge($this->servers, Yaml::parse($response->getContent()), Yaml::parse($template));
        $response->setContent(Yaml::dump($config, 2, 4, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE));
        return $response->header('Cache-Control', 'private, no-store');
    }
}
