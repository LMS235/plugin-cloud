<?php

namespace dokuwiki\plugin\cloud\test;

use dokuwiki\Search\Indexer;
use DokuWikiTest;
use LesserPHP\Lessc;

/**
 * Tests for the configurable colors
 *
 * @group plugin_cloud
 * @group plugins
 */
class ColorTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['cloud', 'tag'];

    public function setUp(): void
    {
        parent::setUp();
        // words with different counts, so several size levels are used
        $pages = [
            'a' => 'one two three four five',
            'b' => 'two three four five',
            'c' => 'three four five',
            'd' => 'four five',
            'e' => 'five {{tag>listed paged}}',
        ];
        foreach ($pages as $id => $text) {
            saveWikiText($id, $text, 'test');
            (new Indexer())->addPage($id);
        }
        saveWikiText('tag:paged', 'Tag page', 'test');
        (new Indexer())->addPage('tag:paged');
    }

    protected function render(string $syntax): string
    {
        $info = [];
        return p_render('xhtml', p_get_instructions($syntax), $info);
    }

    /**
     * @return array<string, string> CSS class => color of the style attribute ('' if none)
     */
    protected function linkColors(string $html): array
    {
        preg_match_all('/<a href="[^"]*" class="([^"]*)"(?: style="color: (#[0-9a-f]{6})")? title/', $html, $m);
        $this->assertNotEmpty($m[1], $html);
        return array_combine($m[1], $m[2]);
    }

    /**
     * Colors of style.less, compiled by the LESS compiler of DokuWiki
     *
     * @return array<string, string> CSS class => color
     */
    protected function lessColors(): array
    {
        $css = (new Lessc())->compile(file_get_contents(__DIR__ . '/../style.less'));
        preg_match_all('/a\.(cloud\d(?:_tag\d)?)\s*\{[^}]*color:\s*(#[0-9a-fA-F]{6})/', $css, $m);
        return array_combine($m[1], array_map('strtolower', $m[2]));
    }

    public function testNoColorsByDefault(): void
    {
        $this->assertStringNotContainsString('style=', $this->render('~~CLOUD~~'));
        $this->assertStringNotContainsString('style=', $this->render('~~TAGCLOUD~~'));
    }

    public function testShadesAreLikeStyleLess(): void
    {
        // the default colors of style.less as settings give exactly the colors of style.less
        global $conf;
        $conf['plugin']['cloud']['color_word'] = '#003F9E';
        $conf['plugin']['cloud']['color_tag_page'] = '#009E08';
        $conf['plugin']['cloud']['color_tag_list'] = '#9E0028';

        $plugin = plugin_load('syntax', 'cloud');
        $method = new \ReflectionMethod($plugin, 'getColors');
        $method->setAccessible(true);
        $colors = [];
        foreach ($method->invoke($plugin) as $suffix => $levels) {
            foreach ($levels as $level => $color) {
                $colors['cloud' . $level . $suffix] = $color;
            }
        }
        $expected = $this->lessColors();
        $this->assertCount(15, $expected);
        ksort($expected);
        ksort($colors);
        $this->assertSame($expected, $colors);
    }

    public function testWordCloud(): void
    {
        global $conf;
        $conf['plugin']['cloud']['color_word'] = '#003F9E';

        $colors = $this->linkColors($this->render('~~CLOUD~~'));
        $this->assertGreaterThanOrEqual(3, count($colors)); // several size levels
        $this->assertSame('#003f9e', $colors['cloud5']); // largest: the base color
        // every level has the color of style.less
        $less = $this->lessColors();
        foreach ($colors as $class => $color) {
            $this->assertSame($less[$class], $color, $class);
        }
    }

    public function testTagCloud(): void
    {
        global $conf;
        $conf['plugin']['cloud']['color_tag_page'] = '#0a0';

        $colors = $this->linkColors($this->render('~~TAGCLOUD~~'));
        $this->assertSame('#00aa00', $colors['cloud5_tag1']); // short form #rgb works
        $this->assertSame('', $colors['cloud5_tag2']); // not configured: style.less
    }

    public function testInvalidColorsAreIgnored(): void
    {
        global $conf;
        $conf['plugin']['cloud']['color_word'] = 'red;background:url(x)';
        $conf['plugin']['cloud']['color_tag_page'] = '#12345';
        $conf['plugin']['cloud']['color_tag_list'] = '"><script>';

        $this->assertStringNotContainsString('style=', $this->render('~~CLOUD~~'));
        $this->assertStringNotContainsString('style=', $this->render('~~TAGCLOUD~~'));
    }
}
