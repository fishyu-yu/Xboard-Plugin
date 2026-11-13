<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException as LaravelRequestException;
use Illuminate\Http\Client\Response as LaravelResponse;

/** Convert failures to static, actionable messages. Never inspect or return provider text/URLs. */
final class ProviderFailure
{
    public static function http(int $status, string $operation): VerificationException
    {
        [$category, $code, $advice] = match ($status) {
            401 => ['authentication', 'REALNAME_PROVIDER_AUTH_FAILED', 'Didit 未接受 API Key，请管理员核对所属应用及密钥是否有效。'],
            403 => ['authorization', 'REALNAME_PROVIDER_FORBIDDEN', 'Didit 拒绝访问，请管理员检查应用权限、工作流授权和 IP 限制。'],
            400, 422 => ['request', 'REALNAME_PROVIDER_BAD_REQUEST', 'Didit 未接受请求参数，请管理员核对 Workflow ID、已发布工作流及回跳地址设置。'],
            402 => ['billing', 'REALNAME_PROVIDER_PAYMENT_REQUIRED', 'Didit 返回计费限制，请管理员检查账户额度及计费状态。'],
            404 => ['resource', 'REALNAME_PROVIDER_NOT_FOUND', 'Didit API 路径或资源不存在，请管理员核对 API 版本、应用和工作流／会话。'],
            405 => ['method', 'REALNAME_PROVIDER_METHOD_NOT_ALLOWED', 'Didit 不接受当前请求方法，请管理员核对 API 版本与接口兼容性。'],
            409 => ['conflict', 'REALNAME_PROVIDER_CONFLICT', 'Didit 返回状态冲突，请先读取现有状态，不要重复新建会话。'],
            429 => ['rate_limit', 'REALNAME_PROVIDER_RATE_LIMITED', 'Didit 请求频率受限，请稍后再试，不要反复新建会话。'],
            default => match (true) {
                $status >= 300 && $status < 400 => ['redirect', 'REALNAME_PROVIDER_REDIRECT_BLOCKED', 'Didit 返回重定向，出于凭据安全未跟随，请管理员核对接口。'],
                $status >= 500 && $status <= 599 => ['provider', 'REALNAME_PROVIDER_UNAVAILABLE', 'Didit 服务端暂时不可用，请稍后重试。'],
                default => ['unexpected_status', 'REALNAME_PROVIDER_UNEXPECTED_STATUS', 'Didit 返回非预期状态，未确认请求成功，请联系管理员。'],
            },
        };
        $displayStatus = $status >= 100 && $status <= 599 ? '（HTTP ' . $status . '）' : '';
        return new VerificationException('Didit ' . self::stage($operation) . '失败' . $displayStatus . '：' . $advice,
            503, $code, self::details($operation, $category, $status));
    }

    public static function transport(\Throwable $error, string $operation): VerificationException
    {
        $connection = false;
        $errno = null;
        $receivedStatus = null;
        // Inspect only typed transport context; never parse messages containing keys or private URLs.
        for ($current = $error, $depth = 0; $current !== null && $depth < 8; $current = $current->getPrevious(), ++$depth) {
            if ($current instanceof RequestException && $current->hasResponse()) {
                $receivedStatus ??= $current->getResponse()->getStatusCode();
            }
            // Laravel converts a failed-status Guzzle exception into this response-bearing type
            // without keeping the Guzzle exception/errno. Recover ONLY the numeric status.
            if ($current instanceof LaravelRequestException && $current->response instanceof LaravelResponse) {
                $receivedStatus ??= $current->response->status();
            }
            if ($current instanceof ConnectionException || $current instanceof ConnectException
                || $current instanceof RequestException || $current instanceof LaravelRequestException) $connection = true;
            if ($current instanceof ConnectException || $current instanceof RequestException) {
                $candidate = $current->getHandlerContext()['errno'] ?? null;
                if (is_int($candidate) && $candidate > 0) $errno = $candidate;
            }
        }
        if ($receivedStatus !== null && ($receivedStatus < 200 || $receivedStatus >= 300)) {
            $failure = self::http($receivedStatus, $operation);
            $details = $failure->diagnostics();
            if ($errno !== null) $details['curl_errno'] = $errno;
            return new VerificationException($failure->getMessage(), $failure->httpStatus, $failure->errorCode, $details);
        }
        // Successful headers do not prove a complete response: a body receive/reset failure is
        // still a transport failure (e.g. HTTP201 + cURL56), never a grant or an automatic retry.
        [$category, $code, $advice] = match (true) {
            in_array($errno, [5, 6], true) => ['dns', 'REALNAME_PROVIDER_DNS_FAILED', '面板服务器无法解析 Didit 或代理地址，请管理员检查 DNS 与出站代理。'],
            $errno === 28 => ['timeout', 'REALNAME_PROVIDER_TIMEOUT', '面板服务器请求 Didit 超时，请检查出站网络；不要自动重试新建会话。'],
            in_array($errno, [35, 51, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91], true) => ['tls', 'REALNAME_PROVIDER_TLS_FAILED', '面板服务器与 Didit 的 TLS／证书校验失败，请检查 CA 证书、系统时间与代理，勿关闭证书校验。'],
            $connection => ['connection', 'REALNAME_PROVIDER_CONNECTION_FAILED', '面板服务器未能连接 Didit，请管理员检查出站网络、代理和防火墙。'],
            default => ['client', 'REALNAME_PROVIDER_CLIENT_ERROR', '本站构建或发送 Didit 请求时出错，请管理员检查配置与 PHP HTTP 客户端依赖。'],
        };
        $details = self::details($operation, $category, $receivedStatus);
        if ($errno !== null) $details['curl_errno'] = $errno;
        $received = $receivedStatus !== null ? '已收到 Didit HTTP ' . $receivedStatus . ' 响应头，但传输未完成。' : '';
        return new VerificationException(self::stage($operation) . '失败：' . $received . $advice, 503, $code, $details);
    }

    public static function invalidResponse(string $operation, ?int $status = null): VerificationException
    {
        return new VerificationException($status === null
            ? '本站记录中的认证会话关联无效，请联系管理员；未授予认证权限。'
            : 'Didit 响应格式或会话关联信息不符合预期，请联系管理员；未授予认证权限。',
            503, 'REALNAME_INVALID_RESPONSE', self::details($operation, $status === null ? 'local_validation' : 'response_validation', $status));
    }

    public static function encryption(): VerificationException
    {
        return new VerificationException('Didit 已返回会话，但本站加密保存失败。请管理员检查现有 APP_KEY 和加密组件；不要重新生成 APP_KEY 或反复新建会话。',
            503, 'REALNAME_ENCRYPTION_FAILED', ['operation' => 'encrypt_session', 'category' => 'local_encryption']);
    }

    private static function stage(string $operation): string
    {
        return $operation === 'create_session' ? '新建认证会话' : '刷新认证结果';
    }

    private static function details(string $operation, string $category, ?int $status = null): array
    {
        $details = ['operation' => $operation, 'category' => $category, 'api_version' => 'v3'];
        if ($status !== null) $details['provider_http_status'] = $status;
        return $details;
    }
}
