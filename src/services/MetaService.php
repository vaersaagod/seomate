<?php
/**
 * SEOMate plugin for Craft CMS 5.x
 *
 * @link      https://www.vaersaagod.no/
 * @copyright Copyright (c) 2024 Værsågod
 */

namespace vaersaagod\seomate\services;

use aelvan\imager\Imager;
use Craft;
use craft\base\Component;
use craft\base\Element;
use craft\base\ElementInterface;
use craft\elements\Asset;
use craft\errors\SiteNotFoundException;
use craft\models\ImageTransform;
use craft\web\Request;
use spacecatninja\imagerx\ImagerX;

use vaersaagod\seomate\helpers\CacheHelper;
use vaersaagod\seomate\helpers\SEOMateHelper;
use vaersaagod\seomate\models\Settings;
use vaersaagod\seomate\SEOMate;

/**
 * @author    Værsågod
 * @package   SEOMate
 * @since     1.0.0
 */
class MetaService extends Component
{
    /**
     * Gets all meta data based on context
     */
    public function getContextMeta(array $context): array
    {
        $settings = SEOMate::getInstance()->getSettings();

        $overrideObject = $context['seomate'] ?? null;

        if ($overrideObject && isset($overrideObject['config'])) {
            SEOMateHelper::updateSettings($settings, $overrideObject['config']);
        }

        if ($overrideObject && isset($overrideObject['element'])) {
            $element = $overrideObject['element'];
        } else {
            $element = SEOMateHelper::getMatchedElementForMeta();
        }

        // Get element meta data and additional meta data. For elements, this is cached per element
        // and template; everything below depends on the template's overrides, and is evaluated
        // on every request (with transformed image URLs cached separately).
        if ($element) {
            $meta = $this->_getCachedElementMeta($element, $overrideObject, $context);
        } else {
            $meta = $this->_getElementAndAdditionalMeta(null, $overrideObject, $context);
        }

        // Overwrite with pre-generated values from template
        if ($overrideObject && isset($overrideObject['meta'])) {
            $this->overrideMeta($meta, $overrideObject['meta']);
        }

        // Add default meta if available
        if (!empty($settings->defaultMeta)) {
            $meta = $this->processDefaultMeta($meta, $context, $settings);
        }

        // Autofill missing attributes
        $meta = $this->autofillMeta($meta, $settings);

        // Parse assets if applicable
        if (!$settings->returnImageAsset) {
            $meta = $this->transformMetaAssets($meta, $settings);
        }

        // Apply restrictions
        if ($settings->applyRestrictions) {
            $meta = $this->applyMetaRestrictions($meta, $settings);
        }
        
        // Filter and encode
        $meta = $this->applyMetaFilters($meta);

        // Add sitename if desirable
        if ($settings->includeSitenameInTitle) {
            $meta = $this->addSitename($meta, $context, $settings);
        }

        return $meta;
    }

    /**
     * Gets all element meta data
     *
     * @param array|null $overrides
     *
     */
    public function getElementMeta(Element $element, ?array $overrides = null): array
    {
        $settings = SEOMate::getInstance()->getSettings();

        if ($overrides && isset($overrides['config'])) {
            SEOMateHelper::updateSettings($settings, $overrides['config']);
        }

        $profile = $this->_getElementProfile($element, $overrides, $settings);

        $meta = [];

        if ($profile && isset($settings->fieldProfiles[$profile])) {
            $fieldProfile = $settings->fieldProfiles[$profile];

            $meta = $this->generateElementMetaByProfile($element, $fieldProfile);
        }

        return $meta;
    }

    /**
     * Gets element meta data based on profile
     */
    public function generateElementMetaByProfile(Element $element, array $profile): array
    {
        $r = [];

        foreach ($profile as $key => $value) {
            $keyType = SEOMateHelper::getMetaTypeByKey($key);
            $r[$key] = $this->getElementPropertyDataByFields($element, $keyType, $value);
        }

        return $r;
    }

    /**
     * Gets the value for a metadata property in *element*, from a list of fields and type.
     */
    public function getElementPropertyDataByFields(Element $element, string $type, array $fields): Asset|string
    {
        foreach ($fields as $fieldDef) {
            $value = SEOMateHelper::getPropertyDataByScopeAndHandle($element, $fieldDef, $type);
            
            if (!empty($value)) {
                return $value;
            }
        }

        return '';
    }

    /**
     * Gets the value for a metadata property in *context*, from a list of fields and type.
     */
    public function getContextPropertyDataByFields(array $context, string $type, array $fields): Asset|string
    {
        foreach ($fields as $fieldDef) {
            if (is_string($fieldDef) && !str_contains(trim($fieldDef), '{')) {
                // Get the deepest scope possible, and the remaining field handle.
                [$primaryScope, $fieldDef] = SEOMateHelper::reduceScopeAndHandle($context, $fieldDef);
                
                if ($primaryScope === null) {
                    continue;
                }
            } else {
                $primaryScope = $context;
            }
            
            $value = SEOMateHelper::getPropertyDataByScopeAndHandle($primaryScope, $fieldDef, $type);
            
            if (!empty($value)) {
                return $value;
            }
        }

        return '';
    }

    /**
     * Transforms meta data assets.
     *
     * @param Settings|null $settings
     *
     */
    public function transformMetaAssets(array $meta, ?Settings $settings = null): array
    {
        if ($settings === null) {
            $settings = SEOMate::getInstance()->getSettings();
        }

        $imageTransformMap = $settings->imageTransformMap;
        $cachedUrls = [];

        foreach ($imageTransformMap as $key => $value) {
            if (isset($meta[$key]) && $meta[$key] !== '') {
                $transform = $value;
                $asset = $meta[$key];

                if ($asset) {
                    try {
                        $meta[$key] = $this->_getCachedTransformedUrl($asset, $transform, $settings, $cachedUrls);
                    } catch (\Throwable $throwable) {
                        Craft::error($throwable->getMessage(), __METHOD__);
                    }

                    $alt = null;

                    // Only assets have an alt text field; image values can also be URLs
                    if ($settings->altTextFieldHandle && $asset instanceof Asset && $asset[$settings->altTextFieldHandle] && ((string)$asset[$settings->altTextFieldHandle] !== '')) {
                        $alt = $asset[$settings->altTextFieldHandle];
                    }

                    if ($key === 'og:image') {
                        if ($alt) {
                            $meta[$key . ':alt'] = $alt;
                        }

                        if (isset($transform['format'])) {
                            $meta[$key . ':type'] = 'image/' . ($transform['format'] === 'jpg' ? 'jpeg' : $transform['format']);
                        }

                        // todo: Ideally, we should get these from the final transform
                        if (isset($transform['width'])) {
                            $meta[$key . ':width'] = $transform['width'];
                        }

                        if (isset($transform['height'])) {
                            $meta[$key . ':height'] = $transform['height'];
                        }
                    }

                    if ($key === 'twitter:image' && $alt) {
                        $meta[$key . ':alt'] = $alt;
                    }
                }
            }
        }

        $this->_saveTransformedUrls($cachedUrls);

        return $meta;
    }

    /**
     * Transforms asset and returns URL.
     *
     * @param null|Settings $settings
     *
     * @throws SiteNotFoundException
     */
    public function getTransformedUrl(Asset|string $asset, array $transform, ?Settings $settings = null): string
    {
        if ($settings === null) {
            $settings = SEOMate::getInstance()->getSettings();
        }

        $imagerPlugin = Craft::$app->getPlugins()->getPlugin('imager-x');

        $transformedUrl = '';

        if ($this->_getUseImager($settings) && $imagerPlugin instanceof ImagerX) {
            try {
                $transformedAsset = $imagerPlugin->imagerx->transformImage($asset, $transform, [], []);

                if ($transformedAsset) {
                    $transformedUrl = $transformedAsset->getUrl();
                }
            } catch (\Throwable $throwable) {
                Craft::error($throwable->getMessage(), __METHOD__);
            }
        } elseif (is_string($asset)) {
            // Without Imager X, only assets can be transformed. Image URLs are used as they are.
            $transformedUrl = $asset;
        } else {
            $generateTransformsBeforePageLoad = Craft::$app->config->general->generateTransformsBeforePageLoad;
            Craft::$app->config->general->generateTransformsBeforePageLoad = true;

            try {
                $imageTransform = new ImageTransform();
                $validKeys = array_keys($imageTransform->getAttributes());
                
                $transform = array_filter($transform, static function($k) use ($validKeys) {
                    return in_array($k, $validKeys, true);
                }, ARRAY_FILTER_USE_KEY);

                $transformedUrl = $asset->getUrl($transform);
            } catch (\Throwable $throwable) {
                Craft::error($throwable->getMessage(), __METHOD__);
            }
            
            Craft::$app->config->general->generateTransformsBeforePageLoad = $generateTransformsBeforePageLoad;
        }

        if (!$transformedUrl) {
            return '';
        }

        return SEOMateHelper::ensureAbsoluteUrl($transformedUrl);
    }

    /**
     * Applies override meta data
     */
    public function overrideMeta(array &$meta, array $overrideMeta): void
    {
        foreach ($overrideMeta as $key => $value) {
            $meta[$key] = $value;
        }
    }

    /**
     * Autofills missing meta data based on autofillMap config setting
     *
     * @param null|Settings $settings
     */
    public function autofillMeta(array $meta, ?Settings $settings = null): array
    {
        if ($settings === null) {
            $settings = SEOMate::getInstance()->getSettings();
        }

        $autofillMap = SEOMateHelper::expandMap($settings->autofillMap);

        foreach ($autofillMap as $key => $value) {
            if (!isset($meta[$key]) && isset($meta[$value])) {
                $meta[$key] = $meta[$value];
            }
        }

        return $meta;
    }

    /**
     * Applies restrictions to meta data.
     *
     * Currently, only maxLength is enforced.
     *
     * @param array $meta
     * @param null|Settings $settings
     * @return array
     */
    public function applyMetaRestrictions(array $meta, ?Settings $settings = null): array
    {
        if ($settings === null) {
            $settings = SEOMate::getInstance()->getSettings();
        }

        $restrictionsMap = SEOMateHelper::expandMap($settings->metaPropertyTypes);

        foreach ($meta as $key => $value) {
            if (isset($restrictionsMap[$key])) {
                $restrictions = $restrictionsMap[$key];

                if ($restrictions['type'] === 'text' && isset($restrictions['maxLength']) && \strlen($value) > $restrictions['maxLength']) {
                    $meta[$key] = mb_substr($value, 0, $restrictions['maxLength'] - strlen($settings->truncateSuffix)) . $settings->truncateSuffix;
                }
            }
        }

        return $meta;
    }
    
    /**
     * Apply any filters and encoding
     */
    public function applyMetaFilters(array $meta): array
    {
        foreach ($meta as $key => $value) {
            // URL-like values (e.g. og:image, twitter:image) are left un-encoded here, so that
            // consumers of the meta array (e.g. getMeta()) get usable URLs. All keys and values are
            // HTML-encoded when the tag is rendered in RenderService::renderMetaTag().
            if (is_string($value) && !str_starts_with($value, 'http') && !str_starts_with($value, '//')) {
                $meta[$key] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8', false);
            }
        }

        return $meta;
    }

    /**
     * Adds sitename to meta properties that should have it, as defined
     * by sitenameTitleProperties config setting.
     *
     * @param null|Settings $settings
     */
    public function addSitename(array $meta, array $context, ?Settings $settings = null): array
    {
        if ($settings === null) {
            $settings = SEOMate::getInstance()->getSettings();
        }

        $siteName = '';

        try {
            if (\is_array($settings->siteName)) {
                $siteName = $settings->siteName[Craft::$app->getSites()->getCurrentSite()->handle] ?? '';
            } elseif ($settings->siteName && \is_string($settings->siteName)) {
                $siteName = $settings->siteName;
            } else {
                $siteName = Craft::$app->getSites()->getCurrentSite()->name ?? '';
            }
        } catch (SiteNotFoundException $siteNotFoundException) {
            Craft::error($siteNotFoundException->getMessage(), __METHOD__);
        }

        if ($siteName !== '') {
            try {
                $siteName = Craft::$app->getView()->renderString($siteName, $context);
            } catch (\Throwable) {
                // Ignore, and continue with the current sitename value
            }
            
            $preString = $settings->sitenamePosition === 'before' ? $siteName . ' ' . $settings->sitenameSeparator . ' ' : '';
            $postString = $settings->sitenamePosition === 'after' ? ' ' . $settings->sitenameSeparator . ' ' . $siteName : '';

            foreach ($settings->sitenameTitleProperties as $property) {
                $metaValue = $preString . ($meta[$property] ?? '') . $postString;
                $meta[$property] = \trim($metaValue, sprintf(' %s', $settings->sitenameSeparator));
            }
        }

        return $meta;
    }

    /**
     * Process and return default meta data
     *
     * @param null|Settings $settings
     */
    public function processDefaultMeta(array $meta, array $context = [], ?Settings $settings = null): array
    {
        if ($settings === null) {
            $settings = SEOMate::getInstance()->getSettings();
        }

        foreach ($settings->defaultMeta as $key => $value) {
            if (!isset($meta[$key]) || $meta[$key] === '') {
                $keyType = SEOMateHelper::getMetaTypeByKey($key);
                $meta[$key] = $this->getContextPropertyDataByFields($context, $keyType, $value);
            }
        }

        return $meta;
    }

    /**
     * Processes and returns additional meta data
     *
     * @param null|Settings $settings
     */
    public function processAdditionalMeta(array $meta, array $context = [], ?Settings $settings = null): array
    {
        if ($settings === null) {
            $settings = SEOMate::getInstance()->getSettings();
        }
        
        foreach ($settings->additionalMeta as $key => $value) {
            // Only values set directly in the config are parsed as Twig. Values returned by a
            // closure are output as-is.
            $isClosureResult = $value instanceof \Closure;

            if ($isClosureResult) {
                $value = $value($context);
            }

            if (is_array($value)) {
                foreach ($value as $subValue) {
                    $renderedValue = $isClosureResult
                        ? (string)($subValue ?? '')
                        : SEOMateHelper::renderString($subValue, $context);

                    if ($renderedValue && $renderedValue !== '') {
                        $meta[$key][] = $renderedValue;
                    }
                }
            } else {
                $meta[$key] = $isClosureResult
                    ? (string)($value ?? '')
                    : SEOMateHelper::renderString($value, $context);
            }
        }

        return $meta;
    }

    /**
     * Gets the element meta data and additional meta data
     */
    private function _getElementAndAdditionalMeta(?Element $element, ?array $overrides, array $context): array
    {
        $meta = $element ? $this->getElementMeta($element, $overrides) : [];

        $settings = SEOMate::getInstance()->getSettings();

        if (!empty($settings->additionalMeta)) {
            $meta = $this->processAdditionalMeta($meta, $context, $settings);
        }

        return $meta;
    }

    /**
     * Gets the element meta data and additional meta data, from the cache when possible. It's cached
     * per site, element, profile and template context (the names of the template's variables).
     */
    private function _getCachedElementMeta(Element $element, ?array $overrides, array $context): array
    {
        // If the settings that this meta data depends on are overridden, the result can't be shared with
        // other calls. Paginated pages after the first aren't cached, since any page number can be requested.
        if (SEOMateHelper::getIsCachedMetaSettingsOverridden() || $this->_getIsPaginated()) {
            return $this->_getElementAndAdditionalMeta($element, $overrides, $context);
        }

        $settings = SEOMate::getInstance()->getSettings();
        $profile = $this->_getElementProfile($element, $overrides, $settings);
        $profile = is_string($profile) ? $profile : '';
        $contextHash = $this->_getContextHash($context);

        $cached = CacheHelper::getElementMetaCache($element, $profile, $contextHash);

        if ($cached !== null) {
            return $this->_hydrateElementMeta($cached);
        }

        // Collect Craft's cache info for every element the meta data is read from, so that the cache
        // is invalidated when any of them is saved, deleted or restored, and doesn't outlive their expiry
        $elementsService = Craft::$app->getElements();
        $elementsService->startCollectingCacheInfo();

        try {
            $elementsService->collectCacheInfoForElement($element);

            // Additional meta data is often read from elements that are already loaded, like global sets
            // and preloaded singles
            foreach ($context as $value) {
                if ($value instanceof ElementInterface) {
                    $elementsService->collectCacheInfoForElement($value);
                }
            }

            $meta = $this->_getElementAndAdditionalMeta($element, $overrides, $context);
        } finally {
            [$sourceDependency, $sourceDuration] = $elementsService->stopCollectingCacheInfo();
        }

        CacheHelper::setElementMetaCache($element, $profile, $contextHash, $this->_dehydrateElementMeta($meta), $sourceDependency, $sourceDuration);

        return $meta;
    }

    /**
     * Returns true if the current request is for a paginated page after the first
     */
    private function _getIsPaginated(): bool
    {
        $request = Craft::$app->getRequest();

        return $request instanceof Request && $request->getPageNum() > 1;
    }

    /**
     * Returns a hash of the names of the template context's variables, so that an element rendered
     * by different templates (or through `craft.seomate.getMeta()`) gets separate cache entries
     */
    private function _getContextHash(array $context): string
    {
        $keys = array_map('strval', array_keys($context));
        sort($keys);

        return md5(implode(',', $keys));
    }

    /**
     * Gets the transformed URL for an image, from the cache when possible. Transformed URLs are cached
     * per asset (one cache entry with all its transforms), and $cachedUrls collects them for the current
     * call, so that they can be saved with _saveTransformedUrls().
     *
     * @throws SiteNotFoundException
     */
    private function _getCachedTransformedUrl(Asset|string $asset, array $transform, Settings $settings, array &$cachedUrls): string
    {
        if (!$asset instanceof Asset || !CacheHelper::getIsCacheEnabled()) {
            return $this->getTransformedUrl($asset, $transform, $settings);
        }

        $transformKey = json_encode([$transform, $this->_getUseImager($settings)]);

        if ($transformKey === false) {
            return $this->getTransformedUrl($asset, $transform, $settings);
        }

        $transformHash = md5($transformKey);
        $assetKey = $asset->siteId . ':' . $asset->id;

        if (!isset($cachedUrls[$assetKey])) {
            $cachedUrls[$assetKey] = [
                'asset' => $asset,
                'urls' => CacheHelper::getTransformedUrlsCache($asset),
                'changed' => false,
            ];
        }

        if (isset($cachedUrls[$assetKey]['urls'][$transformHash])) {
            return $cachedUrls[$assetKey]['urls'][$transformHash];
        }

        $url = $this->getTransformedUrl($asset, $transform, $settings);

        if ($url !== '') {
            $cachedUrls[$assetKey]['urls'][$transformHash] = $url;
            $cachedUrls[$assetKey]['changed'] = true;
        }

        return $url;
    }

    /**
     * Saves the transformed URLs collected by _getCachedTransformedUrl() that weren't cached yet
     */
    private function _saveTransformedUrls(array $cachedUrls): void
    {
        foreach ($cachedUrls as $cached) {
            if ($cached['changed']) {
                CacheHelper::setTransformedUrlsCache($cached['asset'], $cached['urls']);
            }
        }
    }

    /**
     * Returns true if images are transformed with Imager X
     */
    private function _getUseImager(Settings $settings): bool
    {
        return $settings->useImagerIfInstalled && Craft::$app->getPlugins()->getPlugin('imager-x') instanceof ImagerX;
    }

    /**
     * Returns the field profile to use for an element
     */
    private function _getElementProfile(Element $element, ?array $overrides, Settings $settings): ?string
    {
        if ($overrides && isset($overrides['profile'])) {
            return $overrides['profile'];
        }

        return SEOMateHelper::getElementProfile($element, $settings) ?? $settings->defaultProfile ?? null;
    }

    /**
     * Replaces assets in element meta data with references, for caching
     */
    private function _dehydrateElementMeta(array $meta): array
    {
        return array_map(static fn(mixed $value): mixed => $value instanceof Asset
            ? ['assetId' => $value->id, 'siteId' => $value->siteId]
            : $value, $meta);
    }

    /**
     * Replaces asset references in cached element meta data with the assets
     */
    private function _hydrateElementMeta(array $meta): array
    {
        $assetIdsBySite = [];

        foreach ($meta as $value) {
            if (is_array($value) && isset($value['assetId'], $value['siteId'])) {
                $assetIdsBySite[$value['siteId']][] = $value['assetId'];
            }
        }

        if (empty($assetIdsBySite)) {
            return $meta;
        }

        $assets = [];

        foreach ($assetIdsBySite as $siteId => $assetIds) {
            foreach (Asset::find()->id(array_unique($assetIds))->siteId($siteId)->all() as $asset) {
                $assets[$siteId . ':' . $asset->id] = $asset;
            }
        }

        foreach ($meta as $key => $value) {
            if (is_array($value) && isset($value['assetId'], $value['siteId'])) {
                $meta[$key] = $assets[$value['siteId'] . ':' . $value['assetId']] ?? '';
            }
        }

        return $meta;
    }
}
