<?php

declare(strict_types=1);

namespace Tests\Feature\Blocks;

use Symfony\Component\Finder\Finder;
use TallCms\Cms\Filament\Blocks\CallToActionBlock;
use TallCms\Cms\Filament\Blocks\HeroBlock;
use Tests\TestCase;

/**
 * Blade's {{ }} already escapes its output. Wrapping the value in e() as
 * well turns "&" into "&amp;amp;", so browsers lose every query parameter
 * after the first one.
 */
class BlockLinkEscapingTest extends TestCase
{
    private const URL = 'https://example.com/route?api=1&destination=Berlin';

    private function buttonConfig(string $url): array
    {
        return [
            'title' => 'Title',
            'heading' => 'Heading',
            'button_text' => 'Primary',
            'button_link_type' => 'external',
            'button_url' => $url,
            'secondary_button_text' => 'Secondary',
            'secondary_button_link_type' => 'external',
            'secondary_button_url' => $url,
        ];
    }

    public function test_call_to_action_links_keep_their_query_parameters(): void
    {
        $html = CallToActionBlock::toHtml($this->buttonConfig(self::URL), []);

        $this->assertSame(2, substr_count($html, 'href="'.e(self::URL).'"'));
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    public function test_hero_links_keep_their_query_parameters(): void
    {
        $html = HeroBlock::toHtml($this->buttonConfig(self::URL), []);

        $this->assertSame(2, substr_count($html, 'href="'.e(self::URL).'"'));
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    public function test_link_values_are_still_escaped(): void
    {
        $html = CallToActionBlock::toHtml($this->buttonConfig('#"><script>alert(1)</script>'), []);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_no_view_escapes_inside_an_escaping_echo(): void
    {
        $views = Finder::create()->files()->name('*.blade.php')->in([
            base_path('resources/views'),
            base_path('packages/tallcms/cms/resources'),
            base_path('themes'),
        ])->exclude('node_modules');

        $offenders = [];

        foreach ($views as $view) {
            if (preg_match('/\{\{(?!--)[^}]*(?<![\w>:$])e\(/', $view->getContents())) {
                $offenders[] = $view->getPathname();
            }
        }

        $this->assertSame([], $offenders, 'Use {{ $value }} instead of {{ e($value) }}.');
    }
}
