<?php

declare(strict_types=1);

namespace TallCms\Cms\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use ReflectionProperty;
use TallCms\Cms\Filament\Resources\SiteResource\Pages\EditSite;
use TallCms\Cms\Models\Site;
use TallCms\Cms\Models\SiteSetting;
use TallCms\Cms\Services\SiteSettingsService;
use TallCms\Cms\Tests\TestCase;

/**
 * Regression tests for issue #157: EditSite::save() compared submitted values
 * against the raw global row. For settings whose effective default is not
 * null/false (show_powered_by and friends default to true, site_type to
 * 'multi-page'), a missing global row made the comparison use null, so
 * turning a true-default toggle off was treated as "matches global" and no
 * override was written — while leaving the form untouched wrote spurious
 * overrides for text settings with defaults.
 */
class EditSiteSettingDefaultsTest extends TestCase
{
    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        Schema::dropIfExists('tallcms_site_setting_overrides');
        Schema::dropIfExists('tallcms_site_settings');
        Schema::dropIfExists('tallcms_sites');

        Schema::create('tallcms_site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type')->default('text');
            $table->string('group')->default('general');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->index(['key', 'group']);
        });

        Schema::create('tallcms_sites', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('domain')->unique();
            $table->string('theme')->nullable();
            $table->string('locale')->nullable();
            $table->string('uuid')->unique()->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('tallcms_site_setting_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('tallcms_sites')->cascadeOnDelete();
            $table->string('key');
            $table->longText('value')->nullable();
            $table->string('type')->default('text');
            $table->timestamps();
            $table->unique(['site_id', 'key']);
        });
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        SiteSetting::forgetMemoizedDefaultSiteId();
    }

    protected function tearDown(): void
    {
        SiteSetting::forgetMemoizedDefaultSiteId();
        parent::tearDown();
    }

    public function test_turning_off_a_true_default_toggle_writes_an_override_when_no_global_row_exists(): void
    {
        $site = $this->makeSite();

        $this->persist($site, ['show_powered_by' => false]);

        $service = app(SiteSettingsService::class);
        $this->assertTrue($service->hasOverride($site->id, 'show_powered_by'));
        $this->assertFalse((bool) $service->getForSite($site->id, 'show_powered_by', true));
    }

    public function test_turning_the_toggle_back_on_removes_the_override_and_restores_inheritance(): void
    {
        $site = $this->makeSite();
        $service = app(SiteSettingsService::class);
        $service->setForSite($site->id, 'show_powered_by', false, 'boolean');

        $this->persist($site, ['show_powered_by' => true]);

        $this->assertFalse($service->hasOverride($site->id, 'show_powered_by'));
        $this->assertTrue((bool) $service->getForSite($site->id, 'show_powered_by', true));
    }

    public function test_saving_an_untouched_defaulted_text_setting_writes_no_spurious_override(): void
    {
        $site = $this->makeSite();

        // mount() fills these defaults when neither a global row nor an
        // override exists; saving the form unchanged submits them verbatim.
        $this->persist($site, [
            'site_type' => 'multi-page',
            'maintenance_message' => "We're currently performing scheduled maintenance. Please check back soon!",
        ]);

        $this->assertSame(0, DB::table('tallcms_site_setting_overrides')->count());
    }

    public function test_explicit_global_row_still_wins_over_the_code_default(): void
    {
        $site = $this->makeSite();
        $service = app(SiteSettingsService::class);
        DB::table('tallcms_site_settings')->insert([
            'key' => 'show_powered_by',
            'value' => '0',
            'type' => 'boolean',
            'group' => 'branding',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Submitting false now matches the explicit global — no override.
        $this->persist($site, ['show_powered_by' => false]);
        $this->assertFalse($service->hasOverride($site->id, 'show_powered_by'));

        // Submitting true differs from the explicit global — override written.
        $this->persist($site, ['show_powered_by' => true]);
        $this->assertTrue($service->hasOverride($site->id, 'show_powered_by'));
        $this->assertTrue((bool) $service->getForSite($site->id, 'show_powered_by', false));
    }

    private function persist(Site $site, array $data): void
    {
        $page = new EditSite;
        (new ReflectionProperty($page, 'siteRecord'))->setValue($page, $site);

        $method = new ReflectionMethod($page, 'persistSettingOverrides');
        $method->invoke($page, app(SiteSettingsService::class), $site, $data);
    }

    private function makeSite(): Site
    {
        return Site::create([
            'name' => 'Test Site',
            'domain' => 'example.test',
            'is_default' => true,
            'is_active' => true,
        ]);
    }
}
