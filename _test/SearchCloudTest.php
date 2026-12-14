<?php

namespace dokuwiki\plugin\cloud\test;

use DokuWikiTest;

/**
 * Tests for the search cloud (needs the searchstats plugin)
 *
 * @group plugin_cloud
 * @group plugins
 */
class SearchCloudTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['cloud', 'searchstats'];

    public function setUp(): void
    {
        parent::setUp();
        /** @var \helper_plugin_searchstats $helper */
        $helper = plugin_load('helper', 'searchstats');
        foreach (['often', 'often', 'often', 'Blocked', 'Blocked', 'rare', '<b>x</b>'] as $word) {
            $helper->addSearchWord($word);
        }
    }

    protected function render(string $syntax): string
    {
        $info = [];
        return p_render('xhtml', p_get_instructions($syntax), $info);
    }

    public function testSearchCloud(): void
    {
        $html = $this->render('~~SEARCHCLOUD[showCount]~~');

        $this->assertStringContainsString('>often(3)</a>', $html);
        $this->assertStringContainsString('>rare(1)</a>', $html);
        $this->assertStringContainsString('do=search&amp;q=often"', $html);
        // most searched first, as before
        $this->assertLessThan(strpos($html, '>rare('), strpos($html, '>often('));
    }

    public function testSearchWordsAreEscaped(): void
    {
        $html = $this->render('~~SEARCHCLOUD~~');
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
    }

    public function testBlacklistIsAppliedBeforeLimit(): void
    {
        global $conf;
        $conf['plugin']['cloud']['search_blacklist'] = 'blocked';

        // the blacklisted word does not reduce the number of shown words
        $html = $this->render('~~SEARCHCLOUD:2~~');
        $this->assertStringNotContainsString('Blocked', $html);
        $this->assertSame(2, substr_count($html, '<a '));
    }
}
