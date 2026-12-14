<?php

/**
 * Metadata for the configuration manager
 *
 * @author    Matthias Schulte <dokuwiki@lupo49.de>
 */

$meta['minimum_word_length'] = ['numeric', '_min' => 1];
$meta['search_blacklist']    = ['string'];
$meta['word_blacklist']      = ['string'];
$meta['tag_blacklist']       = ['string'];
$meta['list_tags_of_subns']  = ['onoff'];
$meta['stopwords']           = ['multicheckbox', '_choices' => ['word', 'tag', 'search']];
$meta['tag_title']           = ['onoff'];
$meta['color_word']          = ['string', '_pattern' => '/^(#([0-9a-f]{3}){1,2})?\z/i'];
$meta['color_tag_page']      = ['string', '_pattern' => '/^(#([0-9a-f]{3}){1,2})?\z/i'];
$meta['color_tag_list']      = ['string', '_pattern' => '/^(#([0-9a-f]{3}){1,2})?\z/i'];
