<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate\Row;
use Drupal\usda_ars_migrate\ArisDbQueryService;
use Drupal\usda_ars_migrate\UmbracoDbQueryService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Base class for USDA ARS migrate source plugins.
 */
abstract class UsdaArsSource extends SqlBase {

  /**
   * The UmbracoDbQueryService object.
   *
   * @var \Drupal\usda_ars_migrate\UmbracoDbQueryService
   */
  protected $umbracoDbQueryService;

  /**
   * The ArisDbQueryService object.
   *
   * @var \Drupal\usda_ars_migrate\ArisDbQueryService
   */
  protected $arisDbQueryService;

  /**
   * The theme manager.
   *
   * @var ThemeManagerInterface
   */
  protected ThemeManagerInterface $themeManager;

  /**
   * ARS Main Site Theme.
   *
   * @var ActiveTheme
   */
  protected ActiveTheme $theme;

  /**
   * The renderer service.
   *
   * @var RendererInterface
   */
  protected RendererInterface $renderer;

  /**
   * {@inheritdoc}
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, MigrationInterface $migration, StateInterface $state, UmbracoDbQueryService $umbracoDbQueryService, ArisDbQueryService $arisDbQueryService, ThemeManagerInterface $theme_manager, RendererInterface $renderer) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $migration, $state);
    $this->umbracoDbQueryService = $umbracoDbQueryService;
    $this->arisDbQueryService = $arisDbQueryService;
    $this->themeManager = $theme_manager;
    $this->renderer = $renderer;
    $this->theme = \Drupal::service('theme.initialization')->initTheme('usda_ars_uswds');
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition, MigrationInterface $migration = NULL) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $migration,
      $container->get('state'),
      $container->get('usda_ars_migrate.query.umbraco_db'),
      $container->get('usda_ars_migrate.query.aris_db'),
      $container->get('theme.manager'),
      $container->get('renderer')
    );
  }

  /**
   * Get the latest 'changed' timestamp from search_api_item for the given key.
   *
   * @param string $index_id
   *   The Search API index id (e.g., 'aris_public_data').
   * @param string $datasource
   *   The datasource id (e.g., 'aris:aris_people').
   *
   * @return int|null
   *   The latest changed timestamp (unix seconds) or NULL if not found.
   */
  protected function getLatestSearchApiChanged(string $index_id, string $datasource): ?int {
    try {
      $connection = \Drupal::database();
      $query = $connection->select('search_api_item', 's');
      $query->condition('s.index_id', $index_id);
      $query->condition('s.datasource', $datasource);
      $query->addExpression('MAX(changed)', 'max_changed');
      $result = $query->execute()->fetchField();
      if ($result !== FALSE && $result !== NULL) {
        return (int) $result;
      }
    }
    catch (\Exception $e) {
      // Log and proceed without a cutoff if anything goes wrong.
      \Drupal::logger('usda_ars_migrate')->error('Failed to fetch latest Search API changed timestamp: @msg', ['@msg' => $e->getMessage()]);
    }

    return NULL;
  }

  /**
   * Get the migrate_tools "last imported" timestamp for a migration.
   *
   * Note: migrate_tools stores this as milliseconds since epoch at the time
   * the migration completed. Returns NULL if not set.
   */
  protected function getMigrationLastImported(string $migration_id): ?int {
    try {
      $store = \Drupal::keyValue('migrate_last_imported');
      $value = $store->get($migration_id, NULL);
      if ($value === NULL || $value === FALSE) {
        return NULL;
      }
      return (int) $value; // Milliseconds since epoch.
    }
    catch (\Exception $e) {
      \Drupal::logger('usda_ars_migrate')->error('Failed to read migrate_last_imported for @id: @msg', [
        '@id' => $migration_id,
        '@msg' => $e->getMessage(),
      ]);
      return NULL;
    }
  }

  /**
   * Resolve update cutoff based on migrate last-imported timestamps.
   *
   * Prefers the current (update) migration's last imported. If missing and
   * an initial migration id is provided, falls back to that. Returns the
   * cutoff in milliseconds since epoch or NULL if none found.
   */
  protected function resolveUpdateCutoff(?string $initial_migration_id = NULL): ?int {
    $update_id = $this->migration ? $this->migration->id() : NULL;
    if (!empty($update_id)) {
      $ms = $this->getMigrationLastImported($update_id);
      if ($ms) {
        return $ms;
      }
    }
    if (!empty($initial_migration_id)) {
      $ms = $this->getMigrationLastImported($initial_migration_id);
      if ($ms) {
        return $ms;
      }
    }
    return NULL;
  }

  /**
   * Resolve the effective cutoff in seconds for an index/datasource.
   *
   * Logic:
   * - Always consider MAX(search_api_item.changed) for (index_id, datasource).
   * - Optionally (per-settings), also consider the migration "last imported"
   *   time and take the minimum of the two to avoid missing items.
   * - If only one of the sources exists, use it; if neither exists, return NULL.
   *
   * @param string $index_id
   *   Search API index id.
   * @param string $datasource
   *   Datasource id.
   * @param string|null $initial_migration_id
   *   Initial migration id to use as a fallback when the current (update)
   *   migration has not yet recorded a last-imported value.
   *
   * @return int|null
   *   Cutoff as unix timestamp (seconds) or NULL if none could be determined.
   */
  protected function resolveDatasourceCutoff(string $index_id, string $datasource, ?string $initial_migration_id = NULL): ?int {
    // Primary source: MAX(changed) from search_api_item.
    $max_changed = $this->getLatestSearchApiChanged($index_id, $datasource);

    // Optional source: migrate_tools last imported (milliseconds) -> seconds.
    $last_imported_ms = $this->resolveUpdateCutoff($initial_migration_id);
    $last_imported_sec = NULL;
    if (!empty($last_imported_ms)) {
      $last_imported_sec = (int) floor(((int) $last_imported_ms) / 1000);
    }

    // Toggle: whether to include migrate_last_imported in the decision.
    $migration_id = $this->migration ? $this->migration->id() : '';
    $use_last_imported = FALSE;
    try {
      $config = \Drupal::config('usda_aris_public_data.settings');
      $use_last_imported = (bool) $config->get('use_last_imported_cutoff.' . $migration_id);
    }
    catch (\Exception $e) {
      // If config isn't available, default to FALSE (use only max(changed)).
    }

    $chosen = NULL;
    if ($use_last_imported) {
      if ($max_changed !== NULL && $last_imported_sec !== NULL) {
        $chosen = min($max_changed, $last_imported_sec);
      }
      elseif ($max_changed !== NULL) {
        $chosen = $max_changed;
      }
      elseif ($last_imported_sec !== NULL) {
        $chosen = $last_imported_sec;
      }
    }
    else {
      // Default: use max(changed) when available; else last_imported; else none.
      if ($max_changed !== NULL) {
        $chosen = $max_changed;
      }
      elseif ($last_imported_sec !== NULL) {
        $chosen = $last_imported_sec;
      }
    }

    // Log the decision for visibility.
    \Drupal::logger('usda_ars_migrate')->notice(
      'Cutoff resolved for @migration: max_changed=@mc, last_imported=@li, use_last_imported=@use -> chosen=@ch',
      [
        '@migration' => $migration_id,
        '@mc' => ($max_changed !== NULL ? (string) $max_changed : 'NULL'),
        '@li' => ($last_imported_sec !== NULL ? (string) $last_imported_sec : 'NULL'),
        '@use' => $use_last_imported ? '1' : '0',
        '@ch' => ($chosen !== NULL ? (string) $chosen : 'NULL'),
      ]
    );

    return $chosen;
  }

  /**
   * Get a fixed cutoff (seconds) for the current migration run.
   *
   * The first time this is called during a migration run, it computes the
   * cutoff via resolveDatasourceCutoff() and stores it in state keyed by the
   * migration id. Subsequent calls during the same run will reuse the stored
   * value to ensure a constant cutoff across all batches/requests.
   *
   * The value is cleared by an event subscriber on POST_IMPORT/POST_ROLLBACK.
   */
  protected function getFixedCutoff(string $index_id, string $datasource, ?string $initial_migration_id = NULL): ?int {
    $migration_id = $this->migration ? $this->migration->id() : '';
    if ($migration_id === '') {
      return $this->resolveDatasourceCutoff($index_id, $datasource, $initial_migration_id);
    }
    $state_key = "usda_aris_public_data.cutoff.$migration_id";
    try {
      $existing = \Drupal::state()->get($state_key);
      if ($existing !== NULL) {
        return (int) $existing;
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('usda_ars_migrate')->error('Failed to read fixed cutoff state for @id: @msg', [
        '@id' => $migration_id,
        '@msg' => $e->getMessage(),
      ]);
    }

    $computed = $this->resolveDatasourceCutoff($index_id, $datasource, $initial_migration_id);
    if ($computed !== NULL) {
      try {
        \Drupal::state()->set($state_key, (int) $computed);
        \Drupal::logger('usda_ars_migrate')->notice('Fixed cutoff set for @migration: @cutoff (@date UTC).', [
          '@migration' => $migration_id,
          '@cutoff' => (string) $computed,
          '@date' => gmdate('Y-m-d H:i:s', (int) $computed),
        ]);
      }
      catch (\Exception $e) {
        \Drupal::logger('usda_ars_migrate')->error('Failed to persist fixed cutoff for @id: @msg', [
          '@id' => $migration_id,
          '@msg' => $e->getMessage(),
        ]);
      }
    }
    return $computed;
  }

  /**
   * Convert a datetime string (no tz) to SQL Server-like local epoch seconds.
   *
   * SQL Server DATETIME is timezone-naive. Expressions like
   *   DATEDIFF(second, '1970-01-01', DATE_LAST_MOD)
   * effectively compute the difference in the server's local time context.
   * To match that in PHP, interpret the input in the target timezone and
   * subtract the timezone offset at that instant to get a "local-naive"
   * seconds-since-epoch value.
   */
  protected function toSqlLocalEpochSeconds(string $date_string, string $tz_id = 'America/New_York'): int {
    try {
      $tz = new \DateTimeZone($tz_id);
      $dt = new \DateTimeImmutable($date_string, $tz);
      $timestamp_utc = $dt->getTimestamp();
      $offset = $tz->getOffset($dt);
      // Remove the offset to emulate timezone-naive seconds like SQL Server.
      return (int) ($timestamp_utc - $offset);
    }
    catch (\Exception $e) {
      // Fallback: best effort using strtotime (likely UTC on servers).
      return (int) strtotime($date_string);
    }
  }

  /**
   * Adds SEO-specific properties plus 2 page params to the Row.
   *
   * @param array $properties
   *  The source node properties.
   * @param Row $row
   *  The migration Row object.
   * @throws \Exception
   */
  protected function addSeoProperties(array $properties, Row $row) {
    // SEO metatags.
    $keywords = $properties['keywords']->dataNvarchar;
    $html_title = $properties['htmlTitle']->dataNvarchar;
    $page_description = $properties['pageDescription']->dataNtext;
    // Three fields for the page presentation.
    $breadcrumb_label = $properties['breadcrumbLabel']->dataNvarchar;
    if (!empty($properties['hidePageTitle'])) {
      $hide_title = $properties['hidePageTitle']->dataInt;
    }
    else {
      $hide_title = 0;
    }
    $archived = $properties['archiveOption']->dataInt;
    // Add non-empty to the Row.
    if (!empty($keywords)) {
      $row->setSourceProperty('keywords', $keywords);
    }
    if (!empty($html_title)) {
      $row->setSourceProperty('htmlTitle', $html_title . ' | [site:name]');
    }
    if (!empty($page_description)) {
      $row->setSourceProperty('pageDescription', $page_description);
    }
    if (!empty($breadcrumb_label)) {
      $row->setSourceProperty('breadcrumbLabel', $breadcrumb_label);
    }
    if (!empty($hide_title)) {
      $row->setSourceProperty('hidePageTitle', $hide_title);
    }
    if (!empty($archived)) {
      $row->setSourceProperty('archiveOption', $archived);
    }
  }

  /**
   * Adds hyphens to hyphen-less UUID.
   *
   * @param string $value
   *   The UUID to be formatted.
   *
   * @return string
   *   The formatted UUID.
   */
  protected function formatUuid($value) {
    $chunk_length = [8, 4, 4, 4, 12];
    $str_segments = [];
    $offset = 0;
    foreach ($chunk_length as $len) {
      $str_segments[] = substr($value, $offset, $len);
      $offset += $len;
    }
    $uuid = implode('-', $str_segments);
    return strtoupper($uuid);
  }

  /**
   * Gets SD Node ID for given UUID.
   *
   * @param string $uuid
   *   The UUID.
   * @param string $db
   *   The source DB name.
   *
   * @return int|mixed
   *   NULL if failed, Node ID is successful.
   */
  protected function getNodeIdByUuid($uuid, $db) {
    $this->umbracoDbQueryService->getDatabase($db);
    return $this->umbracoDbQueryService->getNodeIdForUUID($uuid);
  }

  /**
   * Gets Main HTML Content for Tellus Row.
   *
   * @param Row $row
   *   Migration Row.
   *
   * @return bool
   *   TRUE if no exceptions, FALSE otherwise.
   */
  protected function getTellusMainContent(Row $row) {
    try {
      $this->umbracoDbQueryService->getDatabase('tellus');
      $properties = $this->umbracoDbQueryService->getNodeProperties($row->getSourceProperty('nodeId'));
      $main_content = $properties['mainContent']->dataNtext;
      if (!empty($main_content)) {
        $row->setSourceProperty('main_content', $main_content);
      }
      return TRUE;
    } catch (\Exception $e) {
      return FALSE;
    }
  }

  /**
   * Gets SD/Aglab Internal Image Cards Properties.
   *
   * @param string $json_content
   *   The Json string.
   * @param integer $node_id
   *   The Node ID.
   * @param string $db
   *   The source DB name.
   *
   * @return array|null
   *   The decoded imageCards Properties or NULL.
   */
  protected function getImageCards(string $json_content, $node_id, string $db) {
    $content_raw = json_decode($json_content, TRUE);
    // If json_decode() has returned NULL, it might be that the data isn't
    // valid utf8 - see http://php.net/manual/en/function.json-decode.php#86997.
    if (is_null($content_raw)) {
      $utf8response = utf8_encode($json_content);
      $content_raw = json_decode($utf8response, TRUE);
    };
    if (empty($content_raw)) {
      return NULL;
    }
    $properties = [];
    // Extract properties.
    if (!empty($areas = $content_raw["sections"][0]["rows"][0]["areas"][0]["controls"])) {
      foreach ($areas as $area) {
        if ($area["value"]["value"]["hidden"] == '1') {
          continue;
        }
        if ($area['value']['dtgeContentTypeAlias'] == 'blImageCards') {
          $image_cards = $area['value']['value']['imageCards'];
          foreach ($image_cards as $card) {
            $card_source_id = NULL;
            $action_link = $card['actionLink'][0];
            if (!empty($action_link['udi']) && $action_link['name'] == 'Learn more') {
              $uuid = substr($action_link['udi'], 15);
              if (!empty($uuid)) {
                $uuid = $this->formatUuid($uuid);
                $card_source_id = $this->getNodeIdByUuid($uuid, $db);
              }
            }
            elseif (!empty($action_link['url'])) {
              $card_source_id = [$node_id, $card['key']];
            }
            if ($card_source_id) {
              $properties['imageCards'][] = [
                'title' => $card['title'],
                'text' => $card['text'],
                'uuid' => $uuid,
                'source_id' => $card_source_id,
              ];
              $properties['imageCardsSourceIds'][] = $card_source_id;
            }
          }
          if (!empty($properties['imageCardsSourceIds'])) {
            $properties['imageCardsSectionTitle'] = $area["value"]["value"]["hideTitle"] !== '1' ? $area['value']['value']['title'] : '';
          }
          break;
        }
      }
    }
    return $properties;
  }

  /**
   * Gets SD/Aglab Image Cards with External Links Properties.
   *
   * @param string $json_content
   *   The Json string.
   * @param string $db
   *   The source DB name.
   *
   * @return array|null
   *   The decoded imageCards Properties or NULL.
   */
  protected function getExternalImageCards(string $json_content, string $db) {
    $content_raw = json_decode($json_content, TRUE);
    // If json_decode() has returned NULL, it might be that the data isn't
    // valid utf8 - see http://php.net/manual/en/function.json-decode.php#86997.
    if (is_null($content_raw)) {
      $utf8response = utf8_encode($json_content);
      $content_raw = json_decode($utf8response, TRUE);
    };
    if (empty($content_raw)) {
      return NULL;
    }
    $properties = [];
    // Extract properties.
    if (!empty($areas = $content_raw["sections"][0]["rows"][0]["areas"][0]["controls"])) {
      foreach ($areas as $area) {
        if ($area["value"]["value"]["hidden"] == '1') {
          continue;
        }
        if ($area['value']['dtgeContentTypeAlias'] == 'blImageCards') {
          $image_cards = $area['value']['value']['imageCards'];
          foreach ($image_cards as $card) {
            $action_link = $card['actionLink'][0];
            // Create Image Card if the link is external
            // or the link label is not "Learn more".
            if ((empty($action_link['udi']) && !empty($action_link['url']))
            || (!empty($action_link['udi']) && $action_link['name'] != 'Learn more')) {
              $link_url = $action_link['url'];
              if ($link_url[0] == '/') {
                $link_url = 'internal:' . $link_url;
              }
              $properties['imageCards'][] = [
                'cardUuid' => $card['key'],
                'title' => $card['title'],
                'body' => $card['text'],
                'image_uuid' => $card['image'],
                'actionLinkUrl' => $link_url,
                'actionLinkName' => $action_link['name'],
              ];
            }
          }
        }
      }
    }
    return $properties;
  }

  /**
   * Decodes Umbraco JSON to HTML.
   *
   * @param $json_text
   *   The input JSON text.
   *
   * @return string
   *   The output HTML.
   */
  protected function decodeBodyColumnedText($json_text) {
    $bodyText = Json::decode($json_text);
    $not_empty = FALSE;
    $i = 0;
    foreach ($bodyText['sections'] as $bSectionsText) {
      $j = 0;
      foreach ($bSectionsText['rows'] as $bRowText) {
        $k = 0;
        foreach ($bRowText['areas'] as $area) {
          if (!empty($area['controls'])) {
            $output = $area['controls'][0]['value'];
            $output = str_replace(['{{PUBLICATIONS}}', '{{PROJECTS}}', '{{NEWS}}'], '', $output);
            $bodyText['sections'][$i]['rows'][$j]['areas'][$k]['controls'][0]['value'] = $output;
            $not_empty = TRUE;
          }
          $k++;
        }
        $j++;
      }
      $i++;
    }

    if ($not_empty) {
      $renderable = [
        '#theme' => 'body_columned_template',
        '#content' => $bodyText,
      ];
      $current_active_theme = $this->themeManager->getActiveTheme();
      $this->themeManager->setActiveTheme($this->theme);
      $html =  $this->renderer->renderPlain($renderable);
      $this->themeManager->setActiveTheme($current_active_theme);
      return $html->__toString();
    }
    return '';
  }

}
