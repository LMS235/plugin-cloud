# DokuWiki Cloud Plugin

Shows a cloud of the most used words of the wiki, of the tags of the
[tag plugin](https://www.dokuwiki.org/plugin:tag) or of the words searched for (recorded by the
[searchstats plugin](https://www.dokuwiki.org/plugin:searchstats)).

Originally written by Esther Brunner, Gina Häußge, Michael Klier, Michael Hamann and the
dokufreaks team (https://github.com/dokufreaks/plugin-cloud).

**This is an unofficial fork** with bug fixes, security fixes and new features. It is not the
version listed on dokuwiki.org, it is provided as is - use it if you like. The documentation at
https://www.dokuwiki.org/plugin:cloud describes the original plugin, this README describes the
fork.

## Requirements

- DokuWiki 2026-07-14 "Mort" or newer (PHP 8.2 or newer): the original plugin breaks on "Mort"
  because of the new search index. Installations on older DokuWiki versions keep the former
  cloud release.
- Optional: tag plugin for `~~TAGCLOUD~~`, searchstats plugin for `~~SEARCHCLOUD~~`

## Usage

```
~~CLOUD~~
~~TAGCLOUD~~
~~SEARCHCLOUD~~
~~TAGCLOUD[showCount,tagns=de]:20>ns1|ns2:sub|.~~
```

| Part              | Meaning                                                                     |
|-------------------|-----------------------------------------------------------------------------|
| `CLOUD`           | most used words of the pages (fulltext index), linked to the search         |
| `TAGCLOUD`        | most used tags, linked to the tag page or the list of tagged pages          |
| `SEARCHCLOUD`     | most searched words, linked to the search, most searched first              |
| `:<number>`       | number of entries, default 50                                               |
| `>ns1\|ns2`       | word and tag cloud: only pages in these namespaces, `.` = root namespace    |
| `[showCount]`     | show the count after each entry, e.g. `wiki(12)`                            |
| `[tagns=<ns>]`    | tag cloud: only tags of this tag namespace, e.g. `de` for `de:unix`         |

- Flags in `[...]` are separated by `,`, case is ignored (`[showcount]` works too).
- Bigger and darker entries are used more often (CSS classes `cloud1` ... `cloud5`).
- Word cloud: counts the pages a word appears on. Namespaces include their subnamespaces.
  If exactly one namespace is given, the links search only in this namespace.
- Tag cloud: counts the tagged pages. Subnamespaces are included if `list_tags_of_subns` is on.
  If exactly one namespace is given, the list of tagged pages shows only this namespace.
- Only pages the user can read and which are not hidden (`hidepages`) are counted, in all clouds.
  The clouds are not cached, every user sees the cloud of the pages they can read.
- Chinese, Japanese and Korean text is indexed character by character: set
  `minimum_word_length` to `1` to show these characters in the word cloud.

## Configuration

| Setting               | Default           | Meaning                                                                 |
|-----------------------|-------------------|-------------------------------------------------------------------------|
| `minimum_word_length` | `2`               | shorter words are not shown (minimum `1`)                               |
| `word_blacklist`      | empty             | words not shown in the word cloud, comma separated, case is ignored     |
| `tag_blacklist`       | empty             | tags not shown in the tag cloud, comma separated, case is ignored       |
| `search_blacklist`    | empty             | words not shown in the search cloud, comma separated, case is ignored   |
| `list_tags_of_subns`  | off               | tag cloud with namespaces: count also pages in their subnamespaces      |
| `stopwords`           | `word,tag,search` | clouds that hide the stopwords                                          |
| `tag_title`           | off               | show tags like the tag plugin: `my_tag` as `my tag`, `cat:tag` as `tag` |
| `color_word`          | empty             | base color of word and search clouds, e.g. `#003f9e`                    |
| `color_tag_page`      | empty             | base color of tags with a tag page, e.g. `#009e08`                      |
| `color_tag_list`      | empty             | base color of tags without a tag page, e.g. `#9e0028`                   |

- Stopwords: `inc/lang/<language>/stopwords.txt` and `conf/stopwords.txt`, one word per line.
  Stopwords are not indexed by DokuWiki, `conf/stopwords.txt` also affects the fulltext index.
- With `tag_title` the full tag is still shown as tooltip. If `useheading` is on and a tag page
  exists, its first heading is shown, as before.
- Colors: `#rgb` or `#rrggbb`, other values are not accepted. The largest entries get the base
  color, smaller ones are lighter and less saturated, like in `style.less`. Empty: the colors of
  `style.less` or `conf/userstyle.less` are used, see [Styling](#styling).

## Styling

The colors can be set in the configuration manager (`color_word`, `color_tag_page`,
`color_tag_list`), they are set as `style` attribute of the links and take precedence over the
style sheets.

The style is defined in `style.less`. Override the variables in `conf/userstyle.less`, e.g. to
change the size or the colors of all clouds without the configuration manager:

```css
/* size factor */
@sF: 2;
/* base colors: word cloud, existing tag pages, other tags (RGB values only) */
@c0: #32CD32;
@c1: #009E08;
@c2: #9E0028;
```

## Compatibility

An update must not change pages that work. Everything that worked with former versions works the
same way:

- Syntax, number, namespaces and the flag `showCount` are unchanged; other unknown prefixes
  (e.g. `~~WORDCLOUD~~`) still show the word cloud, unknown flags are ignored.
- Defaults are unchanged: stopwords are hidden in all clouds, tags are shown as before,
  `list_tags_of_subns` is off.
- The HTML (`div.cloud`, classes `cloud1` ... `cloud5`, `_tag1`, `_tag2`) and the CSS are unchanged.
- Instructions cached by former versions are rendered without errors.

Changed on purpose, because it was broken before:

- The word cloud works on DokuWiki "Mort" (fatal error before) and counts only pages the user can
  read and which are not hidden: words of protected pages were shown to everybody.
- The word cloud supports namespaces (they were ignored before).
- Namespaces with leading or trailing colons work (`>:ns:`), no tags were shown before.
- Links of a cloud with one namespace search or list only in this namespace.
- Blacklists ignore case and spaces around the words; blacklisted search words no longer reduce
  the number of shown words.
- `~~CLOUD:0~~` shows 50 words instead of failing.
- An empty cloud is no longer cached, users with more permissions see their cloud.

## Installation

The extension manager installs and updates the original plugin from dokuwiki.org, not this fork.
Install the fork manually, it replaces an installed original (same folder `lib/plugins/cloud/`):

- Extension manager, tab *Manual Install*, URL
  `https://github.com/LMS235/plugin-cloud/archive/refs/heads/master.zip`, or
- download the ZIP and upload it there, or unpack it into `lib/plugins/cloud/` - if the folder is
  called different it will not work!

Updates of the fork are installed the same way. Existing pages keep working, see
[Compatibility](#compatibility).

## Changes in this fork (2026-12-14)

Fixes and features from the issues and pull requests of the original repository:

- Works on DokuWiki "Mort" with the new search index, no deprecated index functions
  ([#106](https://github.com/dokufreaks/plugin-cloud/issues/106), [#71](https://github.com/dokufreaks/plugin-cloud/issues/71), [#74](https://github.com/dokufreaks/plugin-cloud/pull/74))
- Words of hidden pages and of pages the user can not read are not counted ([#79](https://github.com/dokufreaks/plugin-cloud/issues/79))
- Namespaces with leading or trailing colons ([#85](https://github.com/dokufreaks/plugin-cloud/issues/85))
- Links of a cloud with one namespace stay in this namespace ([#81](https://github.com/dokufreaks/plugin-cloud/issues/81))
- Option `stopwords`: stopwords can be limited to the word cloud ([#80](https://github.com/dokufreaks/plugin-cloud/issues/80))
- Option `tag_title`: tags with spaces instead of underscores and without tag namespace, like the
  tag plugin ([#49](https://github.com/dokufreaks/plugin-cloud/issues/49), [#62](https://github.com/dokufreaks/plugin-cloud/issues/62), [#72](https://github.com/dokufreaks/plugin-cloud/issues/72))
- Flag `tagns`: cloud of the tags of one tag namespace, e.g. one language ([#16](https://github.com/dokufreaks/plugin-cloud/issues/16), [#19](https://github.com/dokufreaks/plugin-cloud/issues/19))
- `minimum_word_length` can be `1` for Chinese, Japanese and Korean words; locale aware sorting
  ([#78](https://github.com/dokufreaks/plugin-cloud/issues/78))
- Tags link to the tag page like the tag plugin, start pages of tag namespaces included
  ([#21](https://github.com/dokufreaks/plugin-cloud/issues/21))

Not changed:

- Tags in original case or with accents ([#53](https://github.com/dokufreaks/plugin-cloud/issues/53), [#34](https://github.com/dokufreaks/plugin-cloud/issues/34)): the tag plugin stores tags as cleaned page ids
- Caching ([#20](https://github.com/dokufreaks/plugin-cloud/issues/20)): the clouds depend on the permissions of the user and are not cached;
  the word cloud of 2000 pages with 5000 words takes about 60 ms
- Pagelist flags for the tag page ([#38](https://github.com/dokufreaks/plugin-cloud/issues/38)): setting `pagelist_flags` of the tag plugin
- New cloud types (contributors [#48](https://github.com/dokufreaks/plugin-cloud/issues/48), phrases [#37](https://github.com/dokufreaks/plugin-cloud/issues/37), related tags [#22](https://github.com/dokufreaks/plugin-cloud/issues/22))

Further changes:

- Requires DokuWiki 2026-07-14 "Mort" or newer
- Flags ignore case (`[showcount]`, as documented on dokuwiki.org)
- Messages are translatable (en, de)
- Settings `color_word`, `color_tag_page`, `color_tag_list`: colors of the clouds in the
  configuration manager
- All values written to the HTML are escaped (hardening)
- Code style according to the DokuWiki coding standard (PSR-12), automated tests

----

(c) 2005 - 2007 by Esther Brunner<br>
(c) 2008 - 2009 by Gina Häußge, Michael Klier<br>
(c) 2012 by Michael Hamann and the cloud plugin team<br>
(c) 2026 Florian Lamml

This program is free software; you can redistribute it and/or modify it under the terms of the
GNU General Public License as published by the Free Software Foundation; version 2 of the License.
See the COPYING file for details.
