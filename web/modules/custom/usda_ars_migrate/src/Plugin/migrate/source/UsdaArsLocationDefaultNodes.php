<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\Core\Database\Query\Condition;
use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;

/**
 * Defines UsdaArsLocations migrate source plugin.
 *
 * This annotation tells Drupal that the name of the MigrateSource plugin
 * implemented by this class is "usda_ars_locations". This is the name
 * that the migration configuration references with the source "plugin" key.
 *
 * @MigrateSource(
 *   id = "usda_ars_location_nodes",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsLocationDefaultNodes extends UsdaArsSource {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('cmsContent', 'c');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->innerJoin('umbracoNode', 'n', 'n.id = c.nodeId');
    $query->innerJoin('cmsDocument', 'd', 'd.nodeId = c.nodeId');
    $query->addField('c', 'nodeId', 'groupId');
    $query->addField('n', 'text', 'groupName');
    $query->addField('n', 'createDate', 'createDate');
    $query->addField('ct', 'alias', 'location_type');
    $query->addField('d', 'updateDate', 'updateDate');
    $query->condition('ct.alias', ['Area', 'ResearchUnit'], 'IN');
    $query->condition('d.published', 1);
    $query->orderBy('c.nodeId', 'ASC');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'groupId' => $this->t('Group ID'),
    ];
    return $fields;
  }

  /**
   * {@inheritdoc}
   */
    public function getIds() {
      return [
        'groupId' => [
          'type' => 'integer',
          'alias' => 'gid',
        ],
        'node_type' => [
          'type' => 'string',
          'alias' => 'node_type',
        ],
      ];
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
    $node_bundles = [
      'about_us' => 'About Us',
      'careers' => 'Careers',
      'collabs' => 'Collaborations',
      'news' => 'News',
      'pubs' => 'Publications',
      'projects' => 'Research Projects',
      'software' => 'Software',
      'staff' => 'Staff Listing',
      ];
    foreach ($it as $row) {
      foreach ($node_bundles as $bundle => $title) {
        $new_row = $row;
        $new_row['gid'] = $row['groupId'];
        $new_row['node_type'] = $bundle;
        $new_row['node_title'] = $row['groupName'] . ': ' . $title;
        $new_row['node_created'] = strtotime($row['createDate']);
        $new_row['node_updated'] = strtotime($row['updateDate']);
        yield ($new_row);
      }
    }
  }
}
