<?php

use PhpParser\Lexer;

/*
 * Before PHP 8.5, PHP_CodeSniffer and PHP-Parser each define the tokens that PHP does not have yet, and PHP-Parser refuses those of the other. So
 * it has to be first. A package with a sniff has this file in `autoload.files` of its composer.json, which is read before PHP_CodeSniffer begins.
 */
require_once dirname(__DIR__, 3).'/vendor/autoload.php';

class_exists(Lexer::class);
