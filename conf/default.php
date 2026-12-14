<?php

/**
 * Default settings for the cloud plugin
 *
 * @author    Matthias Schulte <dokuwiki@lupo49.de>
 */

$conf['minimum_word_length'] = 2;        // minimum length of words in the cloud
$conf['search_blacklist']    = '';       // search words not shown in the cloud, comma separated
$conf['word_blacklist']      = '';       // words not shown in the cloud, comma separated
$conf['tag_blacklist']       = '';       // tags not shown in the cloud, comma separated
$conf['list_tags_of_subns']  = 0;        // tag cloud: also count pages in subnamespaces of the given namespaces
$conf['stopwords']           = 'word,tag,search'; // clouds that hide the stopwords
$conf['tag_title']           = 0;        // show tags like the tag plugin: spaces for underscores, no tag namespace
$conf['color_word']          = '';       // base color of word and search clouds (#rrggbb), empty: style.less
$conf['color_tag_page']      = '';       // base color of tags with a tag page (#rrggbb), empty: style.less
$conf['color_tag_list']      = '';       // base color of tags without a tag page (#rrggbb), empty: style.less
