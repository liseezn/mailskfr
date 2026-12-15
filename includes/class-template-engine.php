<?php
namespace MailSkin;

if (!defined('ABSPATH')) { exit; }

/**
 * Small, deliberately limited Mustache-like renderer for email templates.
 * Supports scalar tokens, truthy/inverted sections and array sections.
 */
final class TemplateEngine {
    public function render(string $template, array $context): string {
        $template = $this->renderArraySections($template, $context);
        $template = $this->renderBooleanSections($template, $context);
        return preg_replace_callback('/{{\\s*([a-zA-Z0-9_.-]+)\\s*}}/', function ($matches) use ($context) {
            $key = $matches[1];
            if (!array_key_exists($key, $context) || is_array($context[$key]) || is_object($context[$key])) {
                return '';
            }
            return (string) $context[$key];
        }, $template) ?? $template;
    }

    private function renderArraySections(string $template, array $context): string {
        $pattern = '/{{#([a-zA-Z0-9_.-]+)}}(.*?){{\\/\\1}}/s';
        for ($pass = 0; $pass < 10; $pass++) {
            $updated = preg_replace_callback($pattern, function ($matches) use ($context) {
                $value = $context[$matches[1]] ?? null;
                if (!is_array($value) || !$this->is_list($value)) {
                    return $matches[0];
                }
                $output = '';
                foreach ($value as $item) {
                    if (!is_array($item)) { continue; }
                    $output .= $this->render($matches[2], array_merge($context, $item));
                }
                return $output;
            }, $template);
            if (!is_string($updated) || $updated === $template) { break; }
            $template = $updated;
        }
        return $template;
    }

    private function renderBooleanSections(string $template, array $context): string {
        $pattern = '/{{([#\\^])([a-zA-Z0-9_.-]+)}}(.*?){{\\/\\2}}/s';
        for ($pass = 0; $pass < 10; $pass++) {
            $updated = preg_replace_callback($pattern, function ($matches) use ($context) {
                $value = $context[$matches[2]] ?? null;
                $truthy = !($value === null || $value === false || $value === '' || $value === [] || $value === 0);
                if ($matches[1] === '^') {
                    return $truthy ? '' : $matches[3];
                }
                return $truthy ? $matches[3] : '';
            }, $template);
            if (!is_string($updated) || $updated === $template) { break; }
            $template = $updated;
        }
        return $template;
    }

    private function is_list(array $value): bool {
        if (function_exists('array_is_list')) { return array_is_list($value); }
        $index = 0;
        foreach ($value as $key => $_) {
            if ($key !== $index++) { return false; }
        }
        return true;
    }
}
