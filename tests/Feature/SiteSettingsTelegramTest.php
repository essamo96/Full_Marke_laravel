<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Support\StudentDeviceLock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class SiteSettingsTelegramTest extends TestCase
{
    use BuildsLibraryScenario;
    use DatabaseTransactions;

    public function test_saving_telegram_options_does_not_drop_device_lock_or_whatsapp(): void
    {
        $s = $this->scenario();
        $s['admin']->givePermissionTo(Permission::firstOrCreate([
            'name' => 'admin.site_settings.edit',
            'guard_name' => 'admin',
        ]));

        $record = SiteSetting::find(1) ?? new SiteSetting(['id' => 1]);
        $record->options = array_merge((array) ($record->options ?? []), [
            StudentDeviceLock::SETTING_KEY => true,
            'support_whatsapp' => '972592753338',
        ]);
        $record->save();

        $this->actingAs($s['admin'], 'admin')
            ->post(route('site_settings.update'), [
                'currency' => 'JOD',
                'support_whatsapp' => '972592753338',
                'telegram_video_open_mode' => 'choice',
                'telegram_protect_content' => '1',
            ])
            ->assertRedirect();

        $fresh = SiteSetting::find(1);
        $this->assertNotNull($fresh);
        $this->assertTrue((bool) ($fresh->options[StudentDeviceLock::SETTING_KEY] ?? false));
        $this->assertSame('972592753338', $fresh->options['support_whatsapp']);
        $this->assertSame('choice', $fresh->options['telegram_video_open_mode']);
        $this->assertTrue((bool) $fresh->options['telegram_protect_content']);
        $this->assertFalse((bool) $fresh->options['telegram_allow_download']);
    }
}
