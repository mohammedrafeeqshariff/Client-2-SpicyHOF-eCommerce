<?php
/**
 * Pay4All Form integration bootstrap.
 *
 * The plugin was previously wired to a private licensing / update-check
 * channel against pay4all.net (Cron, Updater, AdminPage, LicenseManager,
 * Store, DomainNormalizer). Since 1.0.0 it ships free on WordPress.org
 * with no domain activation and no remote gating ; only the Pay4All Form
 * integration remains, so TWINT stays available inside Pay4All Form
 * order flows on shops that also install the free Pay4All Form plugin.
 */

namespace Twnt4All\Pay4All;

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Bootstrap
{
    public static function run() : void
    {
        FormIntegration::bootstrap();
    }
}
