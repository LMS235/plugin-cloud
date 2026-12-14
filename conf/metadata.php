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
