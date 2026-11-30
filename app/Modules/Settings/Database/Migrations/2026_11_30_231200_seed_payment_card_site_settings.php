<?php

use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\Services\SiteSettingsService;
use App\Modules\Settings\Support\SiteSettingDefinitions;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $keys = [
        'payment_card_number',
        'payment_card_holder',
        'payment_bank_name',
    ];

    public function up(): void
    {
        $definitions = SiteSettingDefinitions::all();

        foreach ($this->keys as $key) {
            $definition = $definitions[$key] ?? null;
            if ($definition === null) {
                continue;
            }

            SiteSetting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => SiteSetting::serializeValue($definition['default'] ?? null, $definition['type']),
                    'type' => $definition['type'],
                    'group' => $definition['group'],
                    'autoload' => (bool) ($definition['autoload'] ?? false),
                ],
            );
        }

        app(SiteSettingsService::class)->forgetCache();
    }

    public function down(): void
    {
        SiteSetting::query()->whereIn('key', $this->keys)->delete();
        app(SiteSettingsService::class)->forgetCache();
    }
};
