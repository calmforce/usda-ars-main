<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\Core\Database\Query\Condition;
use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Row;

/**
 * Defines UsdaArsCustomMenus source plugin.
 *
 * This annotation tells Drupal that the name of the MigrateSource plugin
 * implemented by this class is "ars_custom_menus". This is the name
 * that the migration configuration references with the source "plugin" key.
 *
 * @MigrateSource(
 *   id = "ars_custom_menus",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsCustomMenus extends SqlBase {

  /**
   * {@inheritdoc}
   */
  public function query() {
    $query = $this->select('umbracoNode', 'n');
    $query->innerJoin('cmsContent', 'c', 'c.nodeId = n.id');
    $query->innerJoin('cmsPropertyData', 'pd', 'c.nodeId = pd.contentNodeId');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->innerJoin('cmsDocument', 'doc', 'doc.nodeId = pd.contentNodeId AND doc.versionId = pd.versionId');
    $query->addField('n', 'id', 'nodeId');
    $query->addField('n', 'text', 'locationName');
    $query->addField('ct', 'alias', 'locationType');
    $query->condition('doc.published', 1);
    $query->condition('ct.alias', ['Area', 'City', 'ResearchUnit'], 'IN');
    // Custom Menu 1 Label MUST be non-empty.
    $query->condition('pd.propertytypeid', 12385);
   // $query->condition('n.id', 165817);
      //$query->condition('n.id', [169239, 167633], 'IN');
    $query->isNotNull('pd.dataNvarchar');
    $query->orderBy('n.id', 'DESC');

    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'nodeId' => $this->t('Node ID'),
      'locationType' => $this->t('Location Type'),
      'locationName' => $this->t('Location Name'),
      'menus' => $this->t('Menu Data'),
    ];
    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public function getIds() {
    $mode = $this->configuration['mode'] ?? 'menu';
    if ($mode === 'link') {
      return [
        'link_id' => [
          'type' => 'string',
        ],
      ];
    }
    return [
      'nodeId' => [
        'type' => 'integer',
        'alias' => 'n',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function initializeIterator() {
    $it = parent::initializeIterator();
    return $this->getYield($it);
  }

  /**
   * {@inheritdoc}
   */
  protected function doCount() {
    return iterator_count($this->initializeIterator());
  }

  /**
   * Yields rows for migrations.
   */
  public function getYield($it) {
    $mode = $this->configuration['mode'] ?? 'menu';

    foreach ($it as $row) {
      $menus = $this->extractMenu($row['nodeId']);
      if (empty($menus)) {
        continue;
      }

      if ($mode === 'menu') {
        $row['menus'] = $menus;
        yield $row;
      }
      elseif ($mode === 'link') {
        foreach ($menus as $menu_index => $menu) {
          // Top level item
          $top_level_row = $row;
          $top_level_row['menu_index'] = $menu_index;
          $top_level_row['link_index'] = 0;
          $top_level_row['title'] = $menu['label'];
          $top_level_row['uri'] = $menu['is_dropdown'] ? 'route:<nolink>' : ($menu['links'][0]['uri'] ?? 'route:<nolink>');
          $top_level_row['parent'] = NULL;
          $top_level_row['expanded'] = 1;
          // Generate a unique ID for the top level item
          $top_level_row['link_id'] = $row['nodeId'] . '_' . $menu_index . '_0';
          yield $top_level_row;

          // If it's a dropdown, add children
          if ($menu['is_dropdown']) {
            foreach ($menu['links'] as $child_index => $link) {
              $child_row = $row;
              $child_row['menu_index'] = $menu_index;
              $child_row['link_index'] = $child_index + 1;
              $child_row['title'] = $link['title'];
              $child_row['uri'] = $link['uri'];
              $child_row['parent'] = $top_level_row['link_id'];
              $child_row['expanded'] = 0;
              $child_row['link_id'] = $row['nodeId'] . '_' . $menu_index . '_' . ($child_index + 1);
              yield $child_row;
            }
          }
        }
      }
    }
  }

  /**
   * Helper to calculate weight.
   */
  public static function calculateWeight($args) {
    return $args[0] * 100 + $args[1];
  }

  /**
   * Extracts the menu items names and URLs.
   */
  protected function extractMenu($nodeId): array {
    $menus = [];

    // Property IDs:
    // 12385: Custom Menu 1 Label (dataNvarchar)
    // 12386: Custom Menu 1 Single Link (dataNtext - JSON)
    // 12387: Custom Menu 1 Dropdown Links (dataNtext - JSON)
    // 12388: Custom Menu 2 Label (dataNvarchar)
    // 12389: Custom Menu 2 Single Link (dataNtext - JSON)
    // 12390: Custom Menu 2 Dropdown Links (dataNtext - JSON)

    $query = $this->select('cmsPropertyData', 'pd');
    $query->innerJoin('cmsDocument', 'doc', 'doc.nodeId = pd.contentNodeId AND doc.versionId = pd.versionId');
    $query->fields('pd', ['propertytypeid', 'dataNvarchar', 'dataNtext']);
    $query->condition('pd.contentNodeId', $nodeId);
    $query->condition('pd.propertytypeid', [12385, 12386, 12387, 12388, 12389, 12390], 'IN');
    $query->condition('doc.published', 1);
    $results = $query->execute()->fetchAll();

    $data = [];
    foreach ($results as $result) {
      $data[$result['propertytypeid']] = [
        'varchar' => $result['dataNvarchar'],
        'text' => $result['dataNtext'],
      ];
    }

    // Process Menu 1
    if (!empty($data[12385]['varchar'])) {
      $menu1 = [
        'label' => $data[12385]['varchar'],
        'links' => [],
        'is_dropdown' => FALSE,
      ];

      // Single Link
      if (!empty($data[12386]['text'])) {
        $links = json_decode($data[12386]['text'], TRUE);
        if (!empty($links) && is_array($links)) {
          $link = reset($links);
          if (!empty($link['id']) && is_numeric($link['id'])) {
            $link['nodeId'] = $link['id'];
          }
          $url = empty($link['nodeId']) ? ($link['url'] ?? '') : '/node/' . $link['nodeId'];
          if (!empty($url)) {
            if (!str_starts_with($url, 'http') && !str_starts_with($url, 'https')) {
              $url = 'internal:' . $url;
            }
            $menu1['links'][] = [
              'title' => $menu1['label'],
              'uri' => $url,
            ];
          }
        }
      }

      // Dropdown Links (if single link is empty or as an alternative)
      if (empty($menu1['links']) && !empty($data[12387]['text']) && $data[12387]['text'] != '{"fieldsets":[]}') {
        $dropdown = json_decode($data[12387]['text'], TRUE);
        if (!empty($dropdown['fieldsets'])) {
          $menu1['is_dropdown'] = TRUE;
          foreach ($dropdown['fieldsets'] as $fieldset) {
            $label = '';
            $url = '';
            foreach ($fieldset['properties'] as $prop) {
              if ($prop['alias'] == 'label') {
                $label = $prop['value'];
              }
              if ($prop['alias'] == 'link') {
                $link_data = json_decode($prop['value'] ?? '[]', TRUE);
                $link = $link_data[0] ?? [];
                if (!empty($link['id']) && is_numeric($link['id'])) {
                  $link['nodeId'] = $link['id'];
                }
                $url = empty($link['nodeId']) ? ($link['url'] ?? '') : '/node/' . $link['nodeId'];
                if (empty($url)) {
                  continue;
                }
                if (!str_starts_with($url, 'http') && !str_starts_with($url, 'https')) {
                  $url = 'internal:' . $url;
                }
                if (empty($label)) {
                  $label = $link['name'] ?? '';
                }
              }
            }
            if (!empty($label) && ($url !== '')) {
              $menu1['links'][] = [
                'title' => $label,
                'uri' => $url,
              ];
            }
          }
        }
      }

      if (!empty($menu1['links'])) {
        $menus[1] = $menu1;
      }
      elseif (!empty($menu1['label'])) {
        // Actually, if it's a single link, sometimes the label is the link text.
        $menus[1] = $menu1;
      }
    }

    // Process Menu 2
    if (!empty($data[12388]['varchar'])) {
      $menu2 = [
        'label' => $data[12388]['varchar'],
        'links' => [],
        'is_dropdown' => FALSE,
      ];

      // Single Link
      if (!empty($data[12389]['text'])) {
        $links = json_decode($data[12389]['text'], TRUE);
        if (!empty($links) && is_array($links)) {
          $link = reset($links);
          if (!empty($link['id']) && is_numeric($link['id'])) {
            $link['nodeId'] = $link['id'];
          }
          $url = empty($link['nodeId']) ? ($link['url'] ?? '') : '/node/' . $link['nodeId'];
          if (!empty($url)) {
            if (!str_starts_with($url, 'http') && !str_starts_with($url, 'https')) {
              $url = 'internal:' . $url;
            }
            $menu2['links'][] = [
              'title' => $menu2['label'],
              'uri' => $url,
            ];
          }
        }
      }

      // Dropdown Links
      if (empty($menu2['links']) && !empty($data[12390]['text']) && $data[12390]['text'] != '{"fieldsets":[]}') {
        $dropdown = json_decode($data[12390]['text'], TRUE);
        if (!empty($dropdown['fieldsets'])) {
          $menu2['is_dropdown'] = TRUE;
          foreach ($dropdown['fieldsets'] as $fieldset) {
            $label = '';
            $url = '';
            foreach ($fieldset['properties'] as $prop) {
              if ($prop['alias'] == 'label') {
                $label = $prop['value'];
              }
              if ($prop['alias'] == 'link') {
                $link_data = json_decode($prop['value'] ?? '[]', TRUE);
                $link = $link_data[0] ?? [];
                if (!empty($link['id']) && is_numeric($link['id'])) {
                  $link['nodeId'] = $link['id'];
                }
                $url = empty($link['nodeId']) ? ($link['url'] ?? '') : '/node/' . $link['nodeId'];
                if (empty($url)) {
                  continue;
                }
                if (!str_starts_with($url, 'http') && !str_starts_with($url, 'https')) {
                  $url = 'internal:' . $url;
                }
                if (empty($label)) {
                  $label = $link['name'] ?? '';
                }
              }
            }
            if (!empty($label) && ($url !== '')) {
              $menu2['links'][] = [
                'title' => $label,
                'uri' => $url,
              ];
            }
          }
        }
      }

      if (!empty($menu2['links']) || !empty($menu2['label'])) {
        $menus[2] = $menu2;
      }
    }

    return $menus;
  }

}
