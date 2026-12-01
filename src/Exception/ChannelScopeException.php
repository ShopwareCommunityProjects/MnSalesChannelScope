<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Exception;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A refusal of the plugin: HTTP 403 with one of the error codes below; inside
 * a write, Shopware reports it in its write error, which answers HTTP 400. Throw
 * it with the factory methods from your own guards; the message texts and
 * their parameters may change in any version.
 *
 * Public API: stable within a major version (docs/compatibility.md).
 */
class ChannelScopeException extends HttpException
{
    public const WRITE_DENIED = 'MN_CHANNEL_SCOPE__WRITE_DENIED';
    public const SETTINGS_DENIED = 'MN_CHANNEL_SCOPE__SETTINGS_DENIED';
    public const ROUTE_DENIED = 'MN_CHANNEL_SCOPE__ROUTE_DENIED';

    public static function routeDenied(string $route, string $reason): self
    {
        return new self(
            Response::HTTP_FORBIDDEN,
            self::ROUTE_DENIED,
            'Your role may not use {{ route }}: {{ reason }}',
            ['route' => $route, 'reason' => $reason],
        );
    }

    public static function settingsDenied(string $reason): self
    {
        return new self(
            Response::HTTP_FORBIDDEN,
            self::SETTINGS_DENIED,
            'Your role may not access these settings: {{ reason }}',
            ['reason' => $reason],
        );
    }

    public static function writeDenied(string $entity, string $reason): self
    {
        return new self(
            Response::HTTP_FORBIDDEN,
            self::WRITE_DENIED,
            'Your role may not change this {{ entity }}: {{ reason }}',
            ['entity' => $entity, 'reason' => $reason],
        );
    }
}
