<?php

namespace LibreNMS\Plugins\InterfaceAlertPolicyManager\Support;

use Illuminate\Support\Facades\Route;

/** In-app links to LibreNMS's own pages. */
class LibreNmsRoutes
{
    public static function device(int|string $deviceId): string
    {
        // LibreNMS 26.12 split the old device route into named tab routes.
        return route(Route::has('device.overview') ? 'device.overview' : 'device', ['device' => $deviceId]);
    }

    public static function port(int|string $deviceId, int|string $portId): string
    {
        // Laravel's URL generator trims a trailing slash from the supplied path.
        // LibreNMS documents and emits this legacy variable route with one.
        return rtrim(url(self::portPath($deviceId, $portId)), '/').'/';
    }

    public static function absolutePort(string $baseUrl, int|string $deviceId, int|string $portId): string
    {
        return rtrim($baseUrl, '/').'/'.self::portPath($deviceId, $portId);
    }

    private static function portPath(int|string $deviceId, int|string $portId): string
    {
        // Older releases require this variable path and 26.12 redirects it to the port tab.
        return 'device/device='.rawurlencode((string) $deviceId)
            .'/tab=port/port='.rawurlencode((string) $portId).'/';
    }
}
