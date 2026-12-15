<?php
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/class-template-engine.php';

$engine = new MailSkin\\TemplateEngine();
$template = '{{#enabled}}ON{{/enabled}}{{^enabled}}OFF{{/enabled}}|{{#social_links}}<a href="{{url}}">{{label}}</a>{{/social_links}}';
$result = $engine->render($template, [
    'enabled' => true,
    'social_links' => [
        ['url' => 'https://example.com', 'label' => 'Website'],
        ['url' => 'https://example.org', 'label' => 'Community'],
    ],
]);
$expected = 'ON|<a href="https://example.com">Website</a><a href="https://example.org">Community</a>';
if ($result !== $expected) {
    fwrite(STDERR, "Template engine smoke test failed.\nExpected: {$expected}\nActual: {$result}\n");
    exit(1);
}

$empty = $engine->render('{{#enabled}}yes{{/enabled}}{{^enabled}}no{{/enabled}}', ['enabled' => false]);
if ($empty !== 'no') {
    fwrite(STDERR, "Inverted section smoke test failed: {$empty}\n");
    exit(1);
}

echo "Template engine smoke tests passed.\n";
