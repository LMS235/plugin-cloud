<?php

namespace dokuwiki\plugin\cloud\test;

use dokuwiki\Search\Indexer;
use DokuWikiTest;

/**
 * Tests for the tag cloud (needs the tag plugin)
 *
 * @group plugin_cloud
 * @group plugins
 */
class TagCloudTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['cloud', 'tag'];

    public function setUp(): void
    {
        parent::setUp();
        $this->savePage('ns1:a', '{{tag>common multi_word de:unix}}');
        $this->savePage('ns1:sub:b', '{{tag>common de:linux}}');
        $this->savePage('ns2:c', '{{tag>common other en:unix}}');
    }

    protected function savePage(string $id, string $text): void
    {
        saveWikiText($id, $text, 'test');
        (new Indexer())->addPage($id);
    }

    protected function render(string $syntax): string
    {
        $info = [];
        return p_render('xhtml', p_get_instructions($syntax), $info);
    }

    /**
     * @return array<string, array> title (tag) => [name, class, href]
     */
    protected function tags(string $html): array
    {
        preg_match_all('/<a href="([^"]*)" class="([^"]*)" title="([^"]*)">([^<]*)<\/a>/', $html, $matches, PREG_SET_ORDER);
        $tags = [];
        foreach ($matches as $match) {
            $tags[$match[3]] = ['name' => $match[4], 'class' => $match[2], 'href' => $match[1]];
        }
        return $tags;
    }

    public function testTagCloud(): void
    {
        $tags = $this->tags($this->render('~~TAGCLOUD[showCount]~~'));
        $this->assertSame(['common', 'de:linux', 'de:unix', 'en:unix', 'multi_word', 'other'], array_keys($tags));
        $this->assertSame('common(3)', $tags['common']['name']);
        $this->assertStringEndsWith('_tag2', $tags['common']['class']);
        $this->assertStringContainsString('do=showtag&amp;tag=common', $tags['common']['href']);
    }

    public function testNamespaceWithColons(): void
    {
        // #85: leading and trailing colons are ignored
        $tags = $this->tags($this->render('~~TAGCLOUD[showCount]>:ns2:~~'));
        $this->assertSame(['common', 'en:unix', 'other'], array_keys($tags));
        $this->assertSame('common(1)', $tags['common']['name']);
        // #81: the list of tagged pages is limited to the namespace of the cloud
        $this->assertStringContainsString('&amp;ns=ns2', $tags['common']['href']);
    }

    public function testSubnamespaces(): void
    {
        global $conf;
        $conf['plugin']['cloud']['list_tags_of_subns'] = 1;
        $tags = $this->tags($this->render('~~TAGCLOUD[showCount]>ns1~~'));
        $this->assertSame('common(2)', $tags['common']['name']);
        $this->assertArrayHasKey('de:linux', $tags);
    }

    public function testTagNamespaceFlag(): void
    {
        // #16, #19: only tags of one tag namespace
        $tags = $this->tags($this->render('~~TAGCLOUD[tagns=de]~~'));
        $this->assertSame(['de:linux', 'de:unix'], array_keys($tags));
        $this->assertSame('de:unix', $tags['de:unix']['name']);
    }

    public function testTagTitle(): void
    {
        // #49, #62, #72: show tags like the tag plugin does
        global $conf;
        $conf['plugin']['cloud']['tag_title'] = 1;
        $tags = $this->tags($this->render('~~TAGCLOUD~~'));
        $this->assertSame('multi word', $tags['multi_word']['name']);
        $this->assertSame('unix', $tags['de:unix']['name']);
        $this->assertSame('unix', $tags['en:unix']['name']);
    }

    public function testExistingTagPage(): void
    {
        // #21: links to the tag page if it exists, its heading is used with useheading
        global $conf;
        $conf['useheading'] = 1;
        $this->savePage('tag:other', '====== Other things ======');

        $tags = $this->tags($this->render('~~TAGCLOUD~~'));
        $this->assertSame('Other things', $tags['other']['name']);
        $this->assertStringEndsWith('_tag1', $tags['other']['class']);
        $this->assertStringContainsString('id=tag:other', $tags['other']['href']);
        $this->assertStringNotContainsString('showtag', $tags['other']['href']);
    }

    public function testFilters(): void
    {
        global $conf;
        $conf['plugin']['cloud']['tag_blacklist'] = 'OTHER';
        file_put_contents(DOKU_CONF . 'stopwords.txt', "common\n");
        try {
            $tags = $this->tags($this->render('~~TAGCLOUD~~'));
        } finally {
            unlink(DOKU_CONF . 'stopwords.txt');
        }
        $this->assertArrayNotHasKey('other', $tags);
        $this->assertArrayNotHasKey('common', $tags); // stopwords apply to tags by default, as before
    }

    public function testStopwordsDisabledForTags(): void
    {
        // #80: stopwords can be limited to the word cloud
        global $conf;
        $conf['plugin']['cloud']['stopwords'] = 'word';
        file_put_contents(DOKU_CONF . 'stopwords.txt', "common\n");
        try {
            $tags = $this->tags($this->render('~~TAGCLOUD~~'));
        } finally {
            unlink(DOKU_CONF . 'stopwords.txt');
        }
        $this->assertArrayHasKey('common', $tags);
    }

    public function testProtectedPages(): void
    {
        global $conf, $AUTH_ACL;
        $conf['useacl'] = 1;
        $conf['superuser'] = 'admin';
        $AUTH_ACL = [
            '*        @ALL  8',
            'ns2:*    @ALL  0',
        ];
        $_SERVER['REMOTE_USER'] = 'eve';

        $tags = $this->tags($this->render('~~TAGCLOUD~~'));
        $this->assertArrayNotHasKey('other', $tags);
        $this->assertArrayNotHasKey('en:unix', $tags);
    }
}
