<?php
/**
 * SEOMate plugin for Craft CMS 5.x
 *
 * @link      https://www.vaersaagod.no/
 * @copyright Copyright (c) 2024 Værsågod
 */

namespace vaersaagod\seomate\services;

use Craft;
use craft\base\Component;
use craft\helpers\Template;

use Twig\Markup;

use vaersaagod\seomate\helpers\SEOMateHelper;
use vaersaagod\seomate\SEOMate;

/**
 * RenderService Service
 *
 * @author    Værsågod
 * @package   SEOMate
 * @since     1.0.0
 */
class RenderService extends Component
{
    /**
     * Renders meta tag by key and value.
     * Uses tag template from tagTemplateMap config setting.
     */
    public function renderMetaTag(string $key, string|array $value): Markup
    {
        $settings = SEOMate::getInstance()->getSettings();
        $tagTemplateMap = SEOMateHelper::expandMap($settings->tagTemplateMap);
        
        // Set default template
        $template = $tagTemplateMap['default'] ?? '';

        // Check if the key matches a regexp template key
        foreach ($tagTemplateMap as $tagTemplateKey => $tagTemplateValue) {
            if (str_starts_with($tagTemplateKey, '/') && preg_match($tagTemplateKey, $key)) {
                $template = $tagTemplateValue;
            }
        }
        
        // Check if we have an exact match. This will overwrite any regexp match.
        if (isset($tagTemplateMap[$key])) {
            $template = $tagTemplateMap[$key];
        }

        $r = '';

        if (!is_array($value)) {
            $value = [$value];
        }
        
        // HTML-encode the key and values for the tag template. Existing entities are left as-is,
        // so values already encoded by MetaService::applyMetaFilters() aren't double-encoded.
        $encodedKey = htmlspecialchars($key, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);

        try {
            foreach ($value as $val) {
                $r .= Craft::$app->getView()->renderString($template, [
                    'key' => $encodedKey,
                    'value' => htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
                ]);
            }
        } catch (\Throwable $throwable) {
            Craft::error($throwable->getMessage(), __METHOD__);
        }

        return Template::raw($r);
    }
}
