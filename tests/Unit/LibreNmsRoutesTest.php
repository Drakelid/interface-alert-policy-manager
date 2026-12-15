<?php

namespace LibreNMS\Plugins\InterfaceAlertPolicyManager\Tests\Unit;

use Illuminate\Support\Facades\Route;
use LibreNMS\Plugins\InterfaceAlertPolicyManager\Support\LibreNmsRoutes;
use Orchestra\Testbench\TestCase;

class LibreNmsRoutesTest extends TestCase
{
    public function test_device_link_uses_the_overview_route_on_librenms_26_12(): void
    {
        Route::get('device/{device}', fn () => '')->name('device.overview');
        Route::getRoutes()->refreshNameLookups();

        self::assertSame(url('device/16'), LibreNmsRoutes::device(16));
    }

    public function test_device_link_still_works_with_the_older_device_route(): void
    {
        Route::get('device/{device}/{tab?}/{vars?}', fn () => '')->name('device');
        Route::getRoutes()->refreshNameLookups();

        self::assertSame(url('device/16'), LibreNmsRoutes::device('16'));
    }

    public function test_absolute_port_url_uses_librenms_device_variables(): void
    {
        self::assertSame(
            'https://librenms.example.com/device/device=16/tab=port/port=1143/',
            LibreNmsRoutes::absolutePort('https://librenms.example.com/', 16, 1143)
        );
    }
}
