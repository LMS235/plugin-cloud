<?php

namespace dokuwiki\plugin\cloud\test;

use dokuwiki\Search\Indexer;
use DokuWikiTest;

/**
 * Tests for the word cloud
 *
 * @group plugin_cloud
 * @group plugins
 */
class WordCloudTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['cloud'];

    public function setUp(): void
    {
        parent::setUp();
        $this->savePage('public:one', 'alpha alpha beta gamma Mixedcase 2026');
        $this->savePage('public:two', 'alpha beta');
        $this->savePage('other:three', 'alpha delta');
        $this->savePage('root', 'alpha rootword');
        $this->savePage('secret:page', 'alpha secretword');
        $this->savePage('hidden:page', 'alpha hiddenword');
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
     * Words of the rendered cloud with their title (count)
     *
     * @return array<string, string> word => title
     */
    protected function words(string $html): array
    {
        preg_match_all('/<a href="[^"]*" class="(cloud\d)" title="([^"]*)">([^<]*)<\/a>/', $html, $matches);
        return array_combine($matches[3], $matches[2]);
    }

    public function testCountsPagesPerWord(): void
    {
        $words = $this->words($this->render('~~CLOUD~~'));

        $this->assertSame('6', $words['alpha']); // number of pages, not occurrences
        $this->assertSame('2', $words['beta']);
        $this->assertSame('1', $words['gamma']);
        $this->assertSame('1', $words['2026']); // numeric words work
        $this->assertArrayHasKey('mixedcase', $words);
        $this->assertSame(array_keys($words), array_values(array_unique(array_keys($words))));
    }

    public function testSortedAlphabeticallyAndLimited(): void
    {
        $words = array_keys($this->words($this->render('~~CLOUD:2~~')));
        // the two most frequent words, alphabetically
        $this->assertSame(['alpha', 'beta'], $words);
    }

    public function testInvalidNumbersDoNotFail(): void
    {
        $this->assertArrayHasKey('alpha', $this->words($this->render('~~CLOUD:0~~')));
    }

    public function testProtectedAndHiddenPagesAreNotCounted(): void
    {
        global $conf, $AUTH_ACL;
        $conf['useacl'] = 1;
        $conf['superuser'] = 'admin';
        $conf['hidepages'] = 'hidden:.*';
        $AUTH_ACL = [
            '*           @ALL           8',
            'secret:*    @ALL           0',
        ];
        $_SERVER['REMOTE_USER'] = 'eve';

        $words = $this->words($this->render('~~CLOUD~~'));
        $this->assertArrayNotHasKey('secretword', $words);
        $this->assertArrayNotHasKey('hiddenword', $words);
        $this->assertSame('4', $words['alpha']);
    }

    public function testNamespaces(): void
    {
        $words = $this->words($this->render('~~CLOUD>public~~'));
        $this->assertSame('2', $words['alpha']);
        $this->assertArrayNotHasKey('delta', $words);

        $words = $this->words($this->render('~~CLOUD>:public:|other:~~'));
        $this->assertSame('3', $words['alpha']);
        $this->assertArrayHasKey('delta', $words);

        $words = $this->words($this->render('~~CLOUD>.~~'));
        $this->assertSame(['alpha', 'rootword'], array_keys($words));
    }

    public function testSearchLinks(): void
    {
        $html = $this->render('~~CLOUD~~');
        $this->assertStringContainsString('do=search&amp;q=alpha"', $html);

        // one namespace: the search is limited to it
        $html = $this->render('~~CLOUD>public~~');
        $this->assertStringContainsString('do=search&amp;q=alpha%20%40public"', $html);
    }

    public function testFilters(): void
    {
        global $conf;
        $conf['plugin']['cloud']['word_blacklist'] = ' Beta , GAMMA';
        $conf['plugin']['cloud']['minimum_word_length'] = 5;

        $words = $this->words($this->render('~~CLOUD~~'));
        $this->assertArrayNotHasKey('beta', $words);
        $this->assertArrayNotHasKey('gamma', $words);
        $this->assertArrayNotHasKey('2026', $words);
        $this->assertArrayHasKey('alpha', $words);
    }

    public function testStopwords(): void
    {
        file_put_contents(DOKU_CONF . 'stopwords.txt', "Delta\n");
        try {
            $this->assertArrayNotHasKey('delta', $this->words($this->render('~~CLOUD~~')));
        } finally {
            unlink(DOKU_CONF . 'stopwords.txt');
        }
    }

    public function testStopwordsDisabledForWordCloud(): void
    {
        global $conf;
        $conf['plugin']['cloud']['stopwords'] = 'tag,search';
        file_put_contents(DOKU_CONF . 'stopwords.txt', "delta\n");
        try {
            $this->assertArrayHasKey('delta', $this->words($this->render('~~CLOUD~~')));
        } finally {
            unlink(DOKU_CONF . 'stopwords.txt');
        }
    }

    public function testShowCountAndNoCache(): void
    {
        $instructions = p_get_instructions('~~CLOUD[showcount]:1~~');
        $info = [];
        $html = p_render('xhtml', $instructions, $info);
        $this->assertStringContainsString('>alpha(6)</a>', $html);
        $this->assertFalse($info['cache']);
    }

    public function testNoDeprecatedCalls(): void
    {
        global $conf;
        $conf['allowdebug'] = 1;
        $this->render('~~CLOUD~~');
        $log = $conf['logdir'] . '/deprecated/' . date('Y-m-d') . '.log';
        $this->assertFileDoesNotExist($log, @file_get_contents($log) ?: '');
    }
}
