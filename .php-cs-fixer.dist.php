<?php

declare(strict_types=1);

// PER Coding Style 3.0, pinned so a new PHP-CS-Fixer release does not change the style, plus
// docblock rules: a summary that ends with a period, separated groups, and no tag that only
// repeats a native type.
$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__ . '/packages')
    ->append([__FILE__]);

return (new PhpCsFixer\Config())
    ->setRules([
        '@PER-CS3.0' => true,
        'no_superfluous_phpdoc_tags' => ['allow_mixed' => true],
        'phpdoc_separation' => true,
        'phpdoc_summary' => true,
        'phpdoc_trim' => true,
    ])
    ->setFinder($finder);
