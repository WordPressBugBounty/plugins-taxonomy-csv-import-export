<?php
/**
 * Minimal fallback autoloader used when Composer dependencies are unavailable.
 *
 * The official distribution includes vendor/autoload.php. This fallback keeps
 * WordPress operational when a source checkout is installed without vendor;
 * vendor-backed licensing remains disabled until dependencies are restored.
 *
 * @package TaxoCSIE
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( $class_name ) {
		$class_map = array(
			'TaxoCSIE\\Admin'                              => __DIR__ . '/admin.php',
			'TaxoCSIE\\AdminPage'                          => __DIR__ . '/class-admin-page.php',
			'TaxoCSIE\\AddonSettings'                      => __DIR__ . '/class-addon-settings.php',
			'TaxoCSIE\\Assets'                             => __DIR__ . '/assets.php',
			'TaxoCSIE\\Dashboard'                          => __DIR__ . '/dashboard.php',
			'TaxoCSIE\\Freemius'                           => __DIR__ . '/freemius.php',
			'TaxoCSIE\\Helper'                             => __DIR__ . '/helper.php',
			'TaxoCSIE\\CsvReader'                          => __DIR__ . '/class-csv-reader.php',
			'TaxoCSIE\\ImportPlan'                         => __DIR__ . '/class-import-plan.php',
			'TaxoCSIE\\ManagerUsers'                       => __DIR__ . '/class-manager-users.php',
			'TaxoCSIE\\ImportHistory'                      => __DIR__ . '/class-import-history.php',
			'TaxoCSIE\\SupportRequest'                     => __DIR__ . '/class-support-request.php',
			'TaxoCSIE\\UserFormats'                        => __DIR__ . '/class-user-formats.php',
			'TaxoCSIE\\Menu'                               => __DIR__ . '/menu.php',
			'TaxoCSIE\\ReviewPrompt'                       => __DIR__ . '/review-prompt.php',
			'TaxoCSIE\\PromoBanner'                        => __DIR__ . '/promo-banner.php',
			'TaxoCSIE\\OnboardingChecklist'                => __DIR__ . '/onboarding-checklist.php',
			'TaxoCSIE\\Settings'                           => __DIR__ . '/settings.php',
			'TaxoCSIE\\FreemiusOptin'                      => __DIR__ . '/freemius-optin.php',
			'TaxoCSIE\\UpdatesOptin'                       => __DIR__ . '/updates-optin.php',
			'TaxoCSIE\\TermCustomLinks'                    => __DIR__ . '/term-custom-links.php',
			'TaxoCSIE\\AcademyCategoryIcons'               => __DIR__ . '/class-academy-category-icons.php',
			'TaxoCSIE\\TermIcons'                          => __DIR__ . '/class-term-icons.php',
			'TaxoCSIE\\TermRedirects'                      => __DIR__ . '/class-term-redirects.php',
			'TaxoCSIE\\UnusedTerms'                        => __DIR__ . '/class-unused-terms.php',
			'TaxoCSIE\\TermImpact'                         => __DIR__ . '/class-term-impact.php',
			'TaxoCSIE\\TermMetaSources'                    => __DIR__ . '/class-term-meta-sources.php',
			'TaxoCSIE\\AuditScanner'                       => __DIR__ . '/class-audit-scanner.php',
			'TaxoCSIE\\QualityAudit'                       => __DIR__ . '/class-quality-audit.php',
			'TaxoCSIE\\QualityAuditView'                   => __DIR__ . '/class-quality-audit-view.php',
			'TaxoCSIE\\AutoLinks'                          => __DIR__ . '/class-auto-links.php',
			'TaxoCSIE\\AutoLinksView'                      => __DIR__ . '/class-auto-links-view.php',
			'TaxoCSIE\\TermAutoLinkKeywords'               => __DIR__ . '/class-term-auto-link-keywords.php',
			'TaxoCSIE\\AutoLinksStats'                     => __DIR__ . '/class-auto-links-stats.php',
			'TaxoCSIE\\TermCloudWidget'                    => __DIR__ . '/class-term-cloud-widget.php',
			'TaxoCSIE\\TermCloud'                          => __DIR__ . '/class-term-cloud.php',
			'TaxoCSIE\\McpAbilities'                       => __DIR__ . '/class-mcp-abilities.php',
			'TaxoCSIE\\McpAbilitiesView'                   => __DIR__ . '/class-mcp-abilities-view.php',
			'TaxoCSIE\\McpCommand'                         => __DIR__ . '/class-mcp-command.php',
			'TaxoCSIE\\HistoryUndo'                        => __DIR__ . '/class-history-undo.php',
			'TaxoCSIE\\HistoryPage'                        => __DIR__ . '/class-history-page.php',
			'TaxoCSIE\\TermAuditLog'                       => __DIR__ . '/class-term-audit-log.php',
			'TaxoCSIE\\GlobalSearch'                       => __DIR__ . '/class-global-search.php',
			'TaxoCSIE\\TermSnapshot'                       => __DIR__ . '/class-term-snapshot.php',
			'TaxoCSIE\\TermUrlImpact'                      => __DIR__ . '/class-term-url-impact.php',
			'TaxoCSIE\\TermEditReview'                     => __DIR__ . '/class-term-edit-review.php',
			'TaxoCSIE\\TermDeleteReview'                   => __DIR__ . '/class-term-delete-review.php',
			'TaxoCSIE\\PostOrder'                          => __DIR__ . '/class-post-order.php',
			'TaxoCSIE\\PostOrderEditor'                    => __DIR__ . '/class-post-order-editor.php',
			'TaxoCSIE\\TermQueryFilters'                   => __DIR__ . '/term-query-filters.php',
			'TaxoCSIE\\TaxonomyCreator'                    => __DIR__ . '/taxonomy-creator.php',
			'TaxoCSIE\\Modules\\RulesAutoTagging'          => __DIR__ . '/modules/ai-auto-tagging/ai-auto-tagging.php',
			'TaxoCSIE\\Premium\\Bootstrap'                 => dirname( __DIR__ ) . '/premium/class-bootstrap.php',
			'TaxoCSIE\\Premium\\AIAutoTagging'             => dirname( __DIR__ ) . '/premium/class-ai-auto-tagging.php',
			'TaxoCSIE\\Premium\\PremiumAccess'             => dirname( __DIR__ ) . '/premium/class-premium-access.php',
			'TaxoCSIE\\Premium\\DataFormats'               => dirname( __DIR__ ) . '/premium/class-data-formats.php',
			'TaxoCSIE\\Premium\\TermImageManager'          => dirname( __DIR__ ) . '/premium/class-term-image-manager.php',
			'TaxoCSIE\\Premium\\TermImageUI'               => dirname( __DIR__ ) . '/premium/class-term-image-ui.php',
			'TaxoCSIE\\Premium\\PostOrder'                 => dirname( __DIR__ ) . '/premium/class-post-order.php',
			'TaxoCSIE\\Premium\\BulkAssign'                => dirname( __DIR__ ) . '/premium/class-bulk-assign.php',
			'TaxoCSIE\\Premium\\TermBlocks'                => dirname( __DIR__ ) . '/premium/class-term-blocks.php',
			'TaxoCSIE\\Premium\\RelatedPosts'              => dirname( __DIR__ ) . '/premium/class-related-posts.php',
			'TaxoCSIE\\Premium\\AutoLinksSets'             => dirname( __DIR__ ) . '/premium/class-auto-links-sets.php',
			'TaxoCSIE\\Premium\\LinkedTerms'               => dirname( __DIR__ ) . '/premium/class-linked-terms.php',
			'TaxoCSIE\\Premium\\TermOrdering'              => dirname( __DIR__ ) . '/premium/class-term-ordering.php',
			'TaxoCSIE\\Premium\\DuplicateTerms'            => dirname( __DIR__ ) . '/premium/class-duplicate-terms.php',
			'TaxoCSIE\\Premium\\RemoteSync'                => dirname( __DIR__ ) . '/premium/class-remote-sync.php',
			'TaxoCSIE\\Premium\\SiteCompare'               => dirname( __DIR__ ) . '/premium/class-site-compare.php',
			'TaxoCSIE\\Premium\\MultilingualQA'            => dirname( __DIR__ ) . '/premium/class-multilingual-qa.php',
			'TaxoCSIE\\Premium\\TermMetaFields'            => dirname( __DIR__ ) . '/premium/class-term-meta-fields.php',
			'TaxoCSIE\\Premium\\WooCommerceFields'         => dirname( __DIR__ ) . '/premium/class-woocommerce-fields.php',
			'TaxoCSIE\\Premium\\Admin\\AdvancedImportPage' => dirname( __DIR__ ) . '/premium/admin/class-advanced-import-page.php',
			'TaxoCSIE\\Premium\\Admin\\DryRunPreview'      => dirname( __DIR__ ) . '/premium/admin/class-dry-run-preview.php',
			'TaxoCSIE\\Premium\\Admin\\ImportMode'         => dirname( __DIR__ ) . '/premium/admin/class-import-mode.php',
			'TaxoCSIE\\Premium\\Admin\\ImportPresets'      => dirname( __DIR__ ) . '/premium/admin/class-import-presets.php',
			'TaxoCSIE\\Premium\\Admin\\UpdateFields'       => dirname( __DIR__ ) . '/premium/admin/class-update-fields.php',
			'TaxoCSIE\\Premium\\Admin\\BatchImport'        => dirname( __DIR__ ) . '/premium/admin/class-batch-import.php',
			'TaxoCSIE\\Premium\\Admin\\TermMetaTransfer'   => dirname( __DIR__ ) . '/premium/admin/class-term-meta-transfer.php',
			'TaxoCSIE\\Premium\\Admin\\TermMaintenance'    => dirname( __DIR__ ) . '/premium/admin/class-term-maintenance.php',
		);

		if ( isset( $class_map[ $class_name ] ) && is_readable( $class_map[ $class_name ] ) ) {
			require_once $class_map[ $class_name ];
		}
	}
);
