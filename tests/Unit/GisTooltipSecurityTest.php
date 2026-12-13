<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class GisTooltipSecurityTest extends TestCase
{
    public function test_gis_cluster_tooltips_render_untrusted_values_as_text(): void
    {
        $mapView = file_get_contents(dirname(__DIR__, 2) . '/resources/views/gis/map.blade.php');

        $this->assertIsString($mapView);
        $this->assertStringContainsString('content.textContent = String(value ?? \'\');', $mapView);
        $this->assertStringContainsString('bindTextTooltip(cm, `${bucket.county}', $mapView);
        $this->assertStringContainsString('bindTextTooltip(marker, `${bucket.county}', $mapView);
        $this->assertStringNotContainsString('cm.bindTooltip(`${bucket.county}', $mapView);
    }
}
