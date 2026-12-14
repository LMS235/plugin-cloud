<?php

use dokuwiki\Extension\SyntaxPlugin;
use dokuwiki\File\PageResolver;
use dokuwiki\Parsing\Handler;
use dokuwiki\Search\Collection\PageFulltextCollection;
use dokuwiki\Search\Index\MemoryIndex;
use dokuwiki\Search\Tokenizer;
use dokuwiki\Utf8\PhpString;
use dokuwiki\Utf8\Sort;

/**
 * Cloud Plugin: shows a cloud of the most frequently used words, tags or search words
 *
 * @license    GPL 2 (http://www.gnu.org/licenses/gpl.html)
 * @author     Esther Brunner <wikidesign@gmail.com>
 */
class syntax_plugin_cloud extends SyntaxPlugin
{
    /** @var int number of entries when no (valid) number is given */
    protected const DEFAULT_NUM = 50;

    /** @var array<string, string> class suffix of the links => setting with their base color */
    protected const COLOR_SETTINGS = [
        '' => 'color_word',
        '_tag1' => 'color_tag_page',
        '_tag2' => 'color_tag_list',
    ];

    /** @var array<string, true>|null lower case stopwords as keys, loaded on first use */
    protected $stopwords;

    /** @inheritdoc */
    public function getType()
    {
        return 'substition';
    }

    /** @inheritdoc */
    public function getPType()
    {
        return 'block';
    }

    /** @inheritdoc */
    public function getSort()
    {
        return 98;
    }

    /** @inheritdoc */
    public function connectTo($mode)
    {
        $this->Lexer->addSpecialPattern('~~\w*?CLOUD.*?~~', $mode, 'plugin_cloud');
    }

    /**
     * Parse ~~[TAG|SEARCH]CLOUD[flags]:number>ns1|ns2~~
     *
     * @inheritdoc
     */
    public function handle($match, $state, $pos, Handler $handler)
    {
        $match = substr($match, 2, -2); // strip markup

        if (str_starts_with($match, 'TAG')) {
            $type = 'tag';
        } elseif (str_starts_with($match, 'SEARCH')) {
            $type = 'search';
        } else {
            $type = 'word'; // also any other prefix, as before
        }

        [$params, $ns] = array_pad(explode('>', $match, 2), 2, '');
        [$options, $num] = array_pad(explode(':', $params, 2), 2, '');

        $num = is_numeric($num) && (int)$num >= 1 ? (int)$num : self::DEFAULT_NUM;

        $flags = ['showCount' => false];
        if (preg_match('/\[(.*)]/', $options, $matches)) {
            foreach (explode(',', $matches[1]) as $flag) {
                [$key, $value] = array_pad(array_map(trim(...), explode('=', $flag, 2)), 2, null);
                switch (strtolower($key)) {
                    case 'showcount':
                        $flags['showCount'] = true;
                        break;
                    case 'tagns':
                        $flags['tagns'] = cleanID((string)$value);
                        break;
                }
            }
        }

        return [$type, $num, explode('|', $ns), $flags];
    }

    /** @inheritdoc */
    public function render($format, Doku_Renderer $renderer, $data)
    {
        if ($format !== 'xhtml') return false;

        [$type, $num, $namespaces, $flags] = $data;
        $num = max(1, (int)$num); // instructions cached by former versions may contain 0
        $namespaces = $this->cleanNamespaces((array)$namespaces);

        // the cloud depends on the permissions of the user and on the current index
        $renderer->nocache();

        $min = 0;
        $max = 0;
        switch ($type) {
            case 'tag':
                /** @var helper_plugin_tag|null $tag */
                $tag = plugin_load('helper', 'tag');
                if (!$tag) {
                    msg($this->getLang('e_tag'), -1);
                    return false;
                }
                $cloud = $this->getTagCloud($tag, $num, $min, $max, $namespaces, $flags['tagns'] ?? '');
                break;
            case 'search':
                /** @var helper_plugin_searchstats|null $searchstats */
                $searchstats = plugin_load('helper', 'searchstats');
                if (!$searchstats) {
                    msg($this->getLang('e_searchstats'), -1);
                    return false;
                }
                $cloud = $this->getSearchCloud($searchstats, $num, $min, $max);
                $namespaces = []; // search words do not belong to pages
                break;
            default:
                $cloud = $this->getWordCloud($num, $min, $max, $namespaces);
        }
        if ($cloud === []) return false;

        $colors = $this->getColors();
        $renderer->doc .= '<div class="cloud">' . DOKU_LF;
        $delta = ($max - $min) / 16;
        foreach ($cloud as $word => $size) {
            $word = (string)$word; // numeric words become integer array keys
            $level = $this->sizeLevel($size, $min, $delta);

            if ($type === 'tag') {
                [$link, $name, $exists] = $this->tagLink($tag, $word, $namespaces);
                $suffix = $exists ? '_tag1' : '_tag2';
                $title = $word;
            } else {
                $link = $this->searchLink($word, $namespaces);
                $suffix = '';
                $name = $word;
                $title = $size;
            }

            if (!empty($flags['showCount'])) {
                $name .= '(' . $size . ')';
            }
            // the color is built from a validated setting, see getColors()
            $style = isset($colors[$suffix]) ? ' style="color: ' . $colors[$suffix][$level] . '"' : '';
            $renderer->doc .= DOKU_TAB . '<a href="' . $link . '" class="cloud' . $level . $suffix . '"'
                . $style . ' title="' . hsc((string)$title) . '">' . hsc($name) . '</a>' . DOKU_LF;
        }
        $renderer->doc .= '</div>' . DOKU_LF;
        return true;
    }

    /**
     * Size level of an entry, 1 (smallest) to 5 (largest), used in the CSS class cloud<level>
     *
     * @param int $size count of the entry
     * @param int $min lowest count in the cloud
     * @param float $delta 1/16 of the range of the counts
     * @return int
     */
    protected function sizeLevel($size, $min, $delta)
    {
        if ($size < $min + round($delta)) return 1;
        if ($size < $min + round(2 * $delta)) return 2;
        if ($size < $min + round(4 * $delta)) return 3;
        if ($size < $min + round(8 * $delta)) return 4;
        return 5;
    }

    /**
     * Link colors of the configured base colors
     *
     * Like style.less, every smaller level is 10% lighter and 15% less saturated.
     * Empty or invalid settings are skipped, the colors of style.less (or conf/userstyle.less)
     * are used for them.
     *
     * @return array<string, array<int, string>> class suffix => [level => '#rrggbb']
     */
    protected function getColors()
    {
        $colors = [];
        foreach (self::COLOR_SETTINGS as $suffix => $setting) {
            $base = trim((string)$this->getConf($setting));
            if (!preg_match('/^#(?:[0-9a-f]{3}){1,2}\z/i', $base)) continue;
            for ($level = 1; $level <= 5; $level++) {
                $steps = 5 - $level;
                $colors[$suffix][$level] = $this->shadeColor($base, $steps * 0.10, $steps * 0.15);
            }
        }
        return $colors;
    }

    /**
     * Lightens and desaturates a color like the LESS functions lighten() and desaturate()
     *
     * @param string $hex color #rgb or #rrggbb
     * @param float $lighten added to the lightness (0 to 1)
     * @param float $desaturate subtracted from the saturation (0 to 1)
     * @return string color #rrggbb
     */
    protected function shadeColor($hex, $lighten, $desaturate)
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        [$r, $g, $b] = array_map(static fn($c) => hexdec($c) / 255, str_split($hex, 2));

        // RGB to HSL
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        $h = 0;
        $s = 0;
        if ($max != $min) {
            $d = $max - $min;
            $s = $l < 0.5 ? $d / ($max + $min) : $d / (2 - $max - $min);
            if ($max == $r) {
                $h = ($g - $b) / $d + ($g < $b ? 6 : 0);
            } elseif ($max == $g) {
                $h = ($b - $r) / $d + 2;
            } else {
                $h = ($r - $g) / $d + 4;
            }
            $h /= 6;
        }

        $l = min(1, max(0, $l + $lighten));
        $s = min(1, max(0, $s - $desaturate));

        // HSL to RGB
        if ($s == 0) {
            $rgb = [$l, $l, $l];
        } else {
            $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
            $p = 2 * $l - $q;
            $rgb = [
                $this->hueToRgb($p, $q, $h + 1 / 3),
                $this->hueToRgb($p, $q, $h),
                $this->hueToRgb($p, $q, $h - 1 / 3),
            ];
        }
        // round to 6 decimals first: x.5 computed as x.4999999999 is rounded up on every PHP version
        // (PHP 8.4 changed round()), like the LESS compiler does
        return vsprintf('#%02x%02x%02x', array_map(static fn($c) => (int)round(round($c * 255, 6)), $rgb));
    }

    /**
     * @param float $p
     * @param float $q
     * @param float $t hue, shifted for the color channel
     * @return float color channel (0 to 1)
     */
    protected function hueToRgb($p, $q, $t)
    {
        if ($t < 0) $t += 1;
        if ($t > 1) $t -= 1;
        if ($t < 1 / 6) return $p + ($q - $p) * 6 * $t;
        if ($t < 1 / 2) return $q;
        if ($t < 2 / 3) return $p + ($q - $p) * (2 / 3 - $t) * 6;
        return $p;
    }

    /**
     * Clean the namespaces given in the syntax
     *
     * Leading and trailing colons are removed, '.' stands for the root namespace.
     *
     * @param string[] $namespaces
     * @return string[] unique namespaces, empty for all namespaces
     */
    protected function cleanNamespaces(array $namespaces)
    {
        $clean = [];
        foreach ($namespaces as $ns) {
            $ns = trim((string)$ns);
            $ns = $ns === '.' ? '.' : cleanID(trim($ns, ':'));
            if ($ns !== '') $clean[$ns] = $ns;
        }
        return array_values($clean);
    }

    /**
     * Link of a word to the search, limited to the namespace of the cloud
     *
     * Several namespaces or the root namespace can not be expressed in a search query,
     * then the whole wiki is searched.
     *
     * @param string $word
     * @param string[] $namespaces
     * @return string escaped URL
     */
    protected function searchLink($word, array $namespaces)
    {
        $query = $word;
        if (count($namespaces) === 1 && $namespaces[0] !== '.') {
            $query .= ' @' . $namespaces[0];
        }
        return wl('', ['do' => 'search', 'q' => $query]);
    }

    /**
     * Link and name of a tag
     *
     * Like the tag plugin: links to the tag page if it exists, else to the list of tagged pages.
     *
     * @param helper_plugin_tag $tag
     * @param string $word the tag
     * @param string[] $namespaces namespaces of the cloud
     * @return array [escaped URL, name, whether the tag page exists]
     */
    protected function tagLink($tag, $word, array $namespaces)
    {
        global $conf;

        $resolver = new PageResolver($tag->getNamespace() . ':something');
        $id = $resolver->resolveId($word);
        $exists = page_exists($id);

        $name = $this->getConf('tag_title') ? str_replace('_', ' ', noNS($word)) : $word;

        if ($exists) {
            $link = wl($id);
            if ($conf['useheading']) {
                $heading = p_get_first_heading($id, false);
                if (!blank($heading)) $name = $heading;
            }
        } else {
            $params = ['do' => 'showtag', 'tag' => $word];
            // the list of tagged pages supports one namespace
            if (count($namespaces) === 1) $params['ns'] = $namespaces[0];
            $link = wl($id, $params);
        }
        return [$link, $name, $exists];
    }

    /**
     * Returns the stopwords as keys of an array
     *
     * Stopwords are loaded from inc/lang/<language>/stopwords.txt and conf/stopwords.txt.
     *
     * @return array<string, true>
     */
    protected function getStopwords()
    {
        if ($this->stopwords === null) {
            $stopwords = Tokenizer::getStopwords();

            $file = DOKU_CONF . 'stopwords.txt';
            if (file_exists($file)) {
                $stopwords = array_merge($stopwords, file($file, FILE_IGNORE_NEW_LINES));
            }
            $this->stopwords = $this->wordSet($stopwords);
        }
        return $this->stopwords;
    }

    /**
     * Convert a word list to a set with the lower case words as keys
     *
     * @param string[] $words
     * @return array<string, true>
     */
    protected function wordSet(array $words)
    {
        $set = [];
        foreach ($words as $word) {
            $word = PhpString::strtolower(trim($word));
            if ($word !== '') $set[$word] = true;
        }
        return $set;
    }

    /**
     * Applies the filters to the cloud
     *
     * - removes words shorter than the setting 'minimum_word_length'
     * - removes stopwords if enabled for this cloud type in the setting 'stopwords'
     * - removes words of the blacklist setting $blacklistName
     *
     * @param array<string, int> $cloud word => count
     * @param string $type word, tag or search
     * @param string $blacklistName name of the blacklist setting
     * @return array<string, int>
     */
    protected function filterCloud(array $cloud, $type, $blacklistName)
    {
        $minLength = (int)$this->getConf('minimum_word_length');
        $remove = $this->wordSet(explode(',', (string)$this->getConf($blacklistName)));
        if (in_array($type, explode(',', (string)$this->getConf('stopwords')), true)) {
            $remove += $this->getStopwords();
        }

        foreach (array_keys($cloud) as $word) {
            $word = (string)$word;
            if (isset($remove[PhpString::strtolower($word)]) || PhpString::strlen($word) < $minLength) {
                unset($cloud[$word]);
            }
        }
        return $cloud;
    }

    /**
     * Returns the word cloud: the words of the fulltext index and the number of pages they appear on
     *
     * Only pages the user can read, which are not hidden and which are in the given namespaces are counted.
     *
     * @param int $num number of words in the cloud
     * @param int $min returns the lowest count in the cloud
     * @param int $max returns the highest count in the cloud
     * @param string[] $namespaces only count pages in these namespaces and below, '.' = root namespace only
     * @return array<string, int> word => number of pages, sorted by word
     */
    protected function getWordCloud($num, &$min, &$max, array $namespaces)
    {
        $collection = new PageFulltextCollection();
        $pageIndex = new MemoryIndex('page');
        $visible = []; // page RID => bool, every page is checked only once
        $cloud = [];

        $maxGroup = $collection->getTokenIndexMaximum();
        for ($group = 1; $group <= $maxGroup; $group++) {
            $frequencyIndex = $collection->getFrequencyIndex($group);
            if (!$frequencyIndex->exists()) continue;

            $counts = []; // word RID => number of visible pages
            foreach ($frequencyIndex as $rid => $line) {
                if ($line === '') continue;
                $count = 0;
                // a line lists the pages of the word as "pageRID*frequency" tuples
                foreach (explode(':', $line) as $tuple) {
                    if ($tuple === '') continue;
                    $pid = (int)$tuple; // stops at the '*'
                    if (!isset($visible[$pid])) {
                        $visible[$pid] = $this->isVisiblePage($pageIndex->retrieveRow($pid), $namespaces);
                    }
                    if ($visible[$pid]) $count++;
                }
                if ($count > 0) $counts[$rid] = $count;
            }
            if ($counts === []) continue;

            $words = $collection->getTokenIndex($group)->retrieveRows(array_keys($counts));
            foreach ($counts as $rid => $count) {
                $word = $words[$rid] ?? '';
                if ($word !== '') $cloud[$word] = $count;
            }
        }

        $cloud = $this->filterCloud($cloud, 'word', 'word_blacklist');
        return $this->sortCloud($cloud, $num, $min, $max);
    }

    /**
     * Whether a page is counted in the word cloud
     *
     * @param string $id page id, empty for removed pages
     * @param string[] $namespaces
     * @return bool
     */
    protected function isVisiblePage($id, array $namespaces)
    {
        if ($id === '') return false;

        if ($namespaces !== []) {
            $inNamespace = false;
            foreach ($namespaces as $ns) {
                if ($ns === '.' ? !str_contains($id, ':') : str_starts_with($id, $ns . ':')) {
                    $inNamespace = true;
                    break;
                }
            }
            if (!$inNamespace) return false;
        }

        return !isHiddenPage($id) && auth_quickaclcheck($id) >= AUTH_READ;
    }

    /**
     * Returns the tag cloud
     *
     * @param helper_plugin_tag $tag
     * @param int $num number of tags in the cloud
     * @param int $min returns the lowest count in the cloud
     * @param int $max returns the highest count in the cloud
     * @param string[] $namespaces only count pages in these namespaces
     * @param string $tagns only tags in this tag namespace, e.g. 'de' for 'de:unix'
     * @return array<string, int> tag => number of pages, sorted by tag
     */
    protected function getTagCloud($tag, $num, &$min, &$max, array $namespaces, $tagns)
    {
        $cloud = $tag->tagOccurrences([], $namespaces, true, $this->getConf('list_tags_of_subns'));
        if ($tagns !== '') {
            $cloud = array_filter(
                $cloud,
                static fn($word) => str_starts_with((string)$word, $tagns . ':'),
                ARRAY_FILTER_USE_KEY
            );
        }
        $cloud = $this->filterCloud($cloud, 'tag', 'tag_blacklist');
        return $this->sortCloud($cloud, $num, $min, $max);
    }

    /**
     * Returns the cloud of the most searched words
     *
     * @param helper_plugin_searchstats $searchstats
     * @param int $num number of words in the cloud
     * @param int $min returns the lowest count in the cloud
     * @param int $max returns the highest count in the cloud
     * @return array<string, int> word => count, most searched first (as before)
     */
    protected function getSearchCloud($searchstats, $num, &$min, &$max)
    {
        // filter all words first, so the cloud still shows $num words
        $cloud = $this->filterCloud((array)$searchstats->getSearchWordArray(), 'search', 'search_blacklist');
        if ($cloud === []) return [];

        arsort($cloud, SORT_NUMERIC);
        $cloud = array_slice($cloud, 0, $num, true);
        $max = reset($cloud);
        $min = end($cloud);
        return $cloud;
    }

    /**
     * Keeps the $num most frequent entries, sorted alphabetically
     *
     * @param array<string, int> $cloud word => count
     * @param int $num number of entries
     * @param int $min returns the lowest count in the cloud
     * @param int $max returns the highest count in the cloud
     * @return array<string, int>
     */
    protected function sortCloud(array $cloud, $num, &$min, &$max)
    {
        if ($cloud === []) return [];

        arsort($cloud, SORT_NUMERIC);
        $cloud = array_slice($cloud, 0, $num, true);
        $max = reset($cloud);
        $min = end($cloud);
        Sort::ksort($cloud);

        return $cloud;
    }
}
