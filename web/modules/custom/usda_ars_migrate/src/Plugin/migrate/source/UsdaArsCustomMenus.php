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

    $query = $this->select('cmsPropertyData', 'pd');
    $query->innerJoin('cmsDocument', 'doc', 'doc.nodeId = pd.contentNodeId AND doc.versionId = pd.versionId');
    $query->innerJoin('cmsContent', 'c', 'c.nodeId = pd.contentNodeId');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->innerJoin('umbracoNode', 'n', 'pd.contentNodeId =  n.id');
    $query->addField('c','nodeId', 'nodeId');
    $query->addField('ct','alias', 'locationType');
    $query->addField('n','text', 'locationName');
    $query->addField('pd','dataNvarchar', 'menuLabel');
    $query->addField('pd','dataNtext', 'menuLinks');
    $query->condition('doc.published', 1);
    $query->condition('ct.alias', ['Area', 'City', 'ResearchUnit'], 'IN');
    // Custom Menu 1 Label.
    $query->condition('pd.propertytypeid', 12385);
    $query->isNotNull('pd.dataNvarchar');
    $query->orderBy('c.nodeId', 'DESC');

    return $query;
  }

  /**
   * {@inheritdoc}
   */
  /**
   * {@inheritdoc}
   */
  public function getIds() {
    return [
      'nodeId' => [
        'type' => 'integer',
        'alias' => 'nid',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'nodeId' => $this->t('Node ID'),
      'menuLabel' => $this->t('Menu Label'),
    ];
    return $fields;
  }

  /**
   * {@inheritdoc}
   * @throws \Drupal\migrate\MigrateException
   */
  public function initializeIterator() {
    $it = parent::initializeIterator();
    return $this->getYield($it);
  }

  /**
   * {@inheritdoc}
   * Gets the source rows count using Iterator.
   */
  protected function doCount() {
    return iterator_count($this->initializeIterator());
  }

  /**
   * Prepares one row per ncVideoMediaItem JSON row in the source SQL row.
   *
   * @param \Iterator $it
   *   The source Iterator object.
   *
   * @codingStandardsIgnoreStart
   *
   * @return \Generator
   *   A new row, one for each 'image with link' row in the source JSON data.
   *
   * @codingStandardsIgnoreEnd
   */
  public function getYield($it) {
    foreach ($it as $row) {
      $menuItems = $this->extractMenu($row['nodeId']);
      foreach ($menuItems as $index => $menuItem) {
        $new_row = $row;
        /**
         * Filling the new row with the extracted data.
         */
        $new_row['nodeId'] = $menuItem['nodeId'];
        //$new_row['menuLinks'] = $menuItem['menuLinks'];

        yield ($new_row);
      }
    }
  }

  /**
   * Extracts the menu items names and URLs.
   *
   * @param int $nodeId
   *  The node.
   *
   * @return array
   *    The array of menu items.
   */
  protected function extractMenu($nodeId): array {

    $menu_items[] = ['nodeId' => $nodeId];
  /**
   * All menu items for $nodeId are in the table [cmsPropertyData].
   * There are up to 2 menus total. If Custom Menu 1 Label is not empty (extracted by the query() function) - we have at least one menu.
   * Custom Menu 1 can be a single link or a list of links. If it is a single link, it is stored in a row with propertytypeid = 12386 in the dataNtext field as JSON data.
   * If it has multiple links, they are stored in a row with propertytypeid = 12387 in the dataNtext field as JSON data.
   * Custom Menu 2 existence is indicated by the presence of a row with propertytypeid = 12388 and non-empty dataNvarchar field. The dataNvarchar field contains the Menu 2 label.
   * Custom Menu 2 can be a single link or a list of links. If it is a single link, it is stored in a row with propertytypeid = 12389 in the dataNtext field as JSON data.
   * If it has multiple links, they are stored in a row with propertytypeid = 12390 in the dataNtext field as JSON data.
   *
   *
   */
    return $menu_items;
  }

}
