<?php
/**
 * SEOMate plugin for Craft CMS 5.x
 *
 * @link      https://www.vaersaagod.no/
 * @copyright Copyright (c) 2024 Værsågod
 */

namespace vaersaagod\seomate\controllers;

use Craft;
use craft\web\Controller;
use craft\web\Response;
use craft\web\View;

use vaersaagod\seomate\SEOMate;

use yii\base\ExitException;
use yii\web\NotFoundHttpException;

/**
 * Sitemap Controller
 *
 * https://craftcms.com/docs/plugins/controllers
 *
 * @author    Værsågod
 * @package   SEOMate
 * @since     1.0.0
 */
class SitemapController extends Controller
{
    /**
     * The public sitemap actions are anonymous. `submit` is deliberately excluded: it triggers
     * server-side outbound HTTP requests (pinging search engines), so it requires an authenticated
     * session and should be run from a logged-in context or the console.
     */
    protected int|bool|array $allowAnonymous = ['index', 'element', 'custom', 'xsl'];

    /**
     * Action for returning index sitemap
     *
     * @return Response
     * @throws \Throwable
     */
    public function actionIndex(): Response
    {
        return $this->returnXml(
            SEOMate::getInstance()->sitemap->index()
        );
    }

    /**
     * Action for returning element sitemaps
     *
     * @return Response
     * @throws NotFoundHttpException
     * @throws \Throwable
     */
    public function actionElement(): Response
    {
        $params = Craft::$app->getUrlManager()->getRouteParams() ?? [];
        $handle = (string)($params['handle'] ?? '');
        $page = (string)($params['page'] ?? '');

        // Only canonical page numbers ("1", "2", ...), so each sitemap page has exactly one URL
        if ($handle === '' || !preg_match('/^[1-9][0-9]{0,8}$/', $page)) {
            throw new NotFoundHttpException();
        }

        // Only sitemaps that are configured
        if (empty(SEOMate::getInstance()->getSettings()->sitemapConfig['elements'][$handle])) {
            throw new NotFoundHttpException();
        }

        return $this->returnXml(
            SEOMate::getInstance()->sitemap->elements($handle, (int)$page)
        );
    }

    /**
     * Action for returning custom sitemaps
     *
     * @return Response
     */
    public function actionCustom(): Response
    {
        return $this->returnXml(
            SEOMate::getInstance()->sitemap->custom()
        );
    }

    /**
     * Action for submitting sitemap to search engines
     *
     * @return void
     * @throws ExitException
     * @throws \Throwable
     */
    public function actionSubmit(): void
    {
        SEOMate::getInstance()->sitemap->submit();
        Craft::$app->end();
    }

    /**
     * Action for returning the XSLT sitemap stylesheet
     *
     * @return Response
     * @throws \Twig\Error\LoaderError
     * @throws \Twig\Error\RuntimeError
     * @throws \Twig\Error\SyntaxError
     * @throws \yii\base\Exception
     */
    public function actionXsl(): Response
    {
        $xml = Craft::$app->getView()->renderTemplate('seomate/_sitemaps/xsl.twig', [], View::TEMPLATE_MODE_CP);
        $this->response->headers->set('X-Robots-Tag', 'noindex');
        return $this->returnXml($xml);
    }

    /**
     * Helper function for returning an XML response
     *
     * @param string $data
     * @return Response
     */
    private function returnXml(string $data): Response
    {
        $this->response->content = $data;
        $this->response->format = \yii\web\Response::FORMAT_XML;
        return $this->response;
    }
}
