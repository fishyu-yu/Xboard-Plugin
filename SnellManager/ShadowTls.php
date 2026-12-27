<?php

declare(strict_types=1);

namespace Plugin\SnellManager;

use App\Models\Server;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

final class ShadowTls
{
    public static function generate(): string
    {
        return strtr(base64_encode(random_bytes(24)), '+/', '-_');
    }

    public static function stored(Server $node): array
    {
        // Xboard's protocol accessor drops all settings for types outside its whitelist.
        $raw = $node->getRawOriginal('protocol_settings');
        if ($raw === null || $raw === '') return [];
        $settings = json_decode($raw, true);
        if (!is_array($settings)) return ['shadow_tls_enabled' => true];
        return array_intersect_key($settings, array_flip(['shadow_tls_enabled', 'shadow_tls_sni', 'shadow_tls_password']));
    }

    public static function copy(Server $source): array
    {
        $settings = self::stored($source);
        if (!empty($settings['shadow_tls_enabled']) || isset($settings['shadow_tls_password'])) {
            $settings['shadow_tls_password'] = Crypt::encryptString(self::generate());
        }
        return $settings;
    }

    public static function takePassword(Request $request): ?string
    {
        // RequestLog only excludes top-level secrets. Remove this one before validation and audit.
        if ($request->has('shadow_tls_password') || isset($request->query->all()['protocol_settings']['shadow_tls_password'])) {
            throw ValidationException::withMessages(['shadow_tls' => '请通过 Snell 编辑表单提交 ShadowTLS 密码。']);
        }
        $settings = $request->input('protocol_settings');
        if (!is_array($settings)) return null;
        $password = $settings['shadow_tls_password'] ?? null;
        unset($settings['shadow_tls_password']);
        $request->merge(['protocol_settings' => $settings]);
        if ($request->isJson()) {
            // TrimStrings has already run; reject whitespace in the actual submitted values.
            $original = json_decode($request->getContent(), true)['protocol_settings'] ?? [];
            $password = $original['shadow_tls_password'] ?? $password;
            if (isset($original['shadow_tls_sni']) && $original['shadow_tls_sni'] !== ($settings['shadow_tls_sni'] ?? '')) {
                throw ValidationException::withMessages(['shadow_tls_sni' => 'ShadowTLS SNI 不能包含空格。']);
            }
        }
        if ($password === null || $password === '') return null;
        if (!self::validPassword($password)) {
            throw ValidationException::withMessages(['shadow_tls' => 'ShadowTLS 密码须为 16–64 位，只能包含英文字母、数字、下划线或短横线。']);
        }
        return Crypt::encryptString($password);
    }

    public static function normalize(array $input, Server $node, ?string $encrypted): array
    {
        $settings = self::stored($node);
        $enabled = (bool) ($input['shadow_tls_enabled'] ?? $settings['shadow_tls_enabled'] ?? false);
        if (array_key_exists('shadow_tls_sni', $input)) {
            $sni = $input['shadow_tls_sni'];
            if (!$enabled && ($sni === '' || $sni === null)) {
                unset($settings['shadow_tls_sni']);
            } else {
                $settings['shadow_tls_sni'] = $sni;
            }
        }
        if ($encrypted !== null) $settings['shadow_tls_password'] = $encrypted;
        if (!$enabled && !$settings) return [];
        if (($enabled || isset($settings['shadow_tls_sni'], $input['shadow_tls_sni'])) && !self::validSni($settings['shadow_tls_sni'] ?? null)) {
            throw ValidationException::withMessages(['shadow_tls_sni' => '请填写合法的 ShadowTLS SNI 域名，不含协议、端口、路径、空格或通配符。']);
        }
        if ($enabled && self::password($settings) === null) {
            throw ValidationException::withMessages(['shadow_tls' => '启用 ShadowTLS 时必须填写有效的节点密码。']);
        }
        $settings['shadow_tls_enabled'] = $enabled;
        return $settings;
    }

    public static function password(array $settings): ?string
    {
        $encrypted = $settings['shadow_tls_password'] ?? null;
        if (!is_string($encrypted) || $encrypted === '') return null;
        try {
            $value = Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }
        return self::validPassword($value) ? $value : null;
    }

    public static function validSni(mixed $sni): bool
    {
        return is_string($sni) && strlen($sni) <= 253 && str_contains($sni, '.') && !str_ends_with($sni, '.')
            && !filter_var($sni, FILTER_VALIDATE_IP) && filter_var($sni, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    private static function validPassword(#[\SensitiveParameter] mixed $password): bool
    {
        return is_string($password) && preg_match('/\A[A-Za-z0-9_-]{16,64}\z/', $password) === 1;
    }
}
