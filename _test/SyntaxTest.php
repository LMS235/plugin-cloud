<?php

namespace dokuwiki\plugin\cloud\test;

use DokuWikiTest;

/**
 * Tests for parsing the cloud syntax
 *
 * @group plugin_cloud
 * @group plugins
 */
class SyntaxTest extends DokuWikiTest
{
    protected $pluginsEnabled = ['cloud'];

    /**
     * Data of the first plugin instruction of the text
     *
     * @param string $text
     * @return array
     */
    protected function parse($text)
    {
        foreach (p_get_instructions($text) as $instruction) {
            if ($instruction[0] === 'plugin' && $instruction[1][0] === 'cloud') {
                return $instruction[1][1];
            }
        }
        $this->fail('no cloud instruction found');
    }

    public static function provideSyntax(): array
    {
        return [
            'word default' => ['~~CLOUD~~', ['word', 50, [''], ['showCount' => false]]],
            'word number' => ['~~CLOUD:10~~', ['word', 10, [''], ['showCount' => false]]],
            'tag namespaces' => ['~~TAGCLOUD:5>ns1|.|ns2~~', ['tag', 5, ['ns1', '.', 'ns2'], ['showCount' => false]]],
            'search' => ['~~SEARCHCLOUD:7~~', ['search', 7, [''], ['showCount' => false]]],
            'showCount' => ['~~TAGCLOUD[showCount]:10>ns~~', ['tag', 10, ['ns'], ['showCount' => true]]],
            'showcount lower case' => ['~~CLOUD[showcount]~~', ['word', 50, [''], ['showCount' => true]]],
            'tagns' => [
                '~~TAGCLOUD[showCount, tagns=De]~~',
                ['tag', 50, [''], ['showCount' => true, 'tagns' => 'de']]
            ],
            'unknown flag' => ['~~CLOUD[foo]~~', ['word', 50, [''], ['showCount' => false]]],
            'zero' => ['~~CLOUD:0~~', ['word', 50, [''], ['showCount' => false]]],
            'negative' => ['~~CLOUD:-3~~', ['word', 50, [''], ['showCount' => false]]],
            'not numeric' => ['~~CLOUD:abc~~', ['word', 50, [''], ['showCount' => false]]],
            'other prefix as before' => ['~~WORDCLOUD:3~~', ['word', 3, [''], ['showCount' => false]]],
        ];
    }

    /**
     * @dataProvider provideSyntax
     */
    public function testHandle(string $text, array $expected): void
    {
        $this->assertSame($expected, $this->parse($text));
    }

    public function testRenderToleratesInstructionsOfFormerVersions(): void
    {
        // former versions stored the number unchecked and flags without the tagns key
        $plugin = plugin_load('syntax', 'cloud');
        $renderer = new \Doku_Renderer_xhtml();
        $plugin->render('xhtml', $renderer, ['word', 0, [''], []]);
        $this->assertIsString($renderer->doc);
        $this->assertFalse($renderer->info['cache']);
    }

    public function testOtherFormatsAreIgnored(): void
    {
        $plugin = plugin_load('syntax', 'cloud');
        $renderer = new \Doku_Renderer_metadata();
        $this->assertFalse($plugin->render('metadata', $renderer, ['word', 50, [''], []]));
    }
}
