<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class StudentPlayerChromeTest extends TestCase
{
    public function test_mobile_controls_are_a_bottom_column_not_a_wrapping_cluster(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 2).'/public/assets/js/student-secure-media-player.js');

        $this->assertStringContainsString('smp-ctrl-row', $js);
        $this->assertStringContainsString('flex-direction:column', $js);
        $this->assertStringContainsString('flex-wrap:nowrap', $js);
        $this->assertStringContainsString('bottom:84px', $js);
        $this->assertStringContainsString('width:44px;height:44px', $js);
        $this->assertStringContainsString('smp-save-short', $js);
        $this->assertStringContainsString('fillPair', $js);
        $this->assertStringNotContainsString('flex:1 1 100%;order:8', $js);
        $this->assertDoesNotMatchRegularExpression('/\.smp-controls\{[^}]*flex-wrap:wrap/', $js);
    }
}
