<?php

declare(strict_types=1);

$rules = [
    '@Symfony' => true,
    '@Symfony:risky' => true,
    '@PHP84Migration' => true,
    'yoda_style' => ['equal' => true, 'identical' => true, 'less_and_greater' => false],
    'phpdoc_to_comment' => false,
    'error_suppression' => [
        'mute_deprecation_error' => false,
        'noise_remaining_usages' => true,
    ],
    'blank_line_before_statement' => [
        'statements' => [
            'break',
            'case',
            'continue',
            'default',
            'exit',
            'return',
            'switch',
            'throw',
            'try',
            'while',
        ],
    ],
    'concat_space' => ['spacing' => 'none'],
    'ternary_to_null_coalescing' => true,
    'no_useless_else' => true,
    'array_indentation' => true,
    'multiline_whitespace_before_semicolons' => [
        'strategy' => 'new_line_for_chained_calls',
    ],
    'ordered_traits' => false,
    'string_implicit_backslashes' => ['double_quoted' => 'escape', 'heredoc' => 'escape', 'single_quoted' => 'ignore'],
    'explicit_string_variable' => true,
    'strict_param' => true,
    'declare_strict_types' => true,
    'strict_comparison' => true,
    'void_return' => true,
    'phpdoc_var_annotation_correct_order' => true,
    'nullable_type_declaration_for_default_null_value' => true,
    'no_unreachable_default_argument_value' => true,
    'global_namespace_import' => false,
    'operator_linebreak' => ['only_booleans' => false, 'position' => 'beginning'],
    'method_chaining_indentation' => true,
];

return new PhpCsFixer\Config()
    ->setRiskyAllowed(true)
    ->setRules($rules)
    ->setFinder(
        PhpCsFixer\Finder::create()
            ->in(__DIR__)
            ->exclude(['var', 'vendor'])
    )
    ->setCacheFile('.php-cs-fixer.cache')
;
