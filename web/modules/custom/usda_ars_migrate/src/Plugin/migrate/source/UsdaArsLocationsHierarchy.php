<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\Core\Database\Query\Condition;
use Drupal\migrate\Row;

/**
 * Defines UsdaArsHQSubgroups migrate source plugin.
 *
 * This annotation tells Drupal that the name of the MigrateSource plugin
 * implemented by this class is "usda_locations_hierarchy". This is the name
 * that the migration configuration references with the source "plugin" key.
 *
 * @MigrateSource(
 *   id = "usda_locations_hierarchy",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsLocationsHierarchy extends UsdaArsSource {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('cmsContent', 'c');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->innerJoin('umbracoNode', 'n', 'n.id = c.nodeId');
    $query->innerJoin('cmsDocument', 'd', 'd.nodeId = c.nodeId');
    // Add the parent tables.
    $query->leftJoin('umbracoNode', 'pn', 'pn.id = n.parentID');
    $query->leftJoin('cmsContent', 'pc', 'pn.id = pc.nodeId');
    $query->leftJoin('cmsContentType', 'pct', 'pct.nodeId = pc.contentType');
    $query->leftJoin('cmsDocument', 'pd', 'pd.nodeId = pc.nodeId');

    $query->addField('c', 'nodeId', 'nodeId');
    $query->addField('n', 'text', 'nodeName');
    $query->addField('d', 'updateDate', 'updateDate');
    $query->addField('ct', 'alias', 'ContentType');
    $query->addField('pct', 'alias', 'parent_type');
    $query->addField('pn', 'level', 'parent_level');
    $query->fields('n', ['nodeUser', 'sortOrder', 'createDate', 'parentID', 'level', 'path']);
    $query->condition('d.published', 1);
    $query->condition('ct.alias', ['Area', 'City', 'ResearchUnit'], 'IN');
    // Parent has to be published as well.
    $or_condition = new Condition('OR');
    $or_condition->condition('pd.published', 1);
    // NationalProgramMain has ParentID == -1, so published == NULL
    $or_condition->isNull('pd.published');
    $query->condition('pd.published', 1);
    //$query->condition('n.id', [169099, 169114, 169513, 169523, 169533, 169555, 169572], 'IN');
    $query->condition('n.level', [1,2,3,4,5], 'IN');
    $query->orderBy('n.level', 'ASC');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'nodeId' => $this->t('Node ID'),
      'nodeName' => $this->t('Title'),
      'sortOrder' => $this->t('Sort Order'),
      'createDate' => $this->t('Date Created'),
      'updateDate' => $this->t('Date Updated'),
      'nodeUser' => $this->t('Node User'),
    ];
    return $fields;
  }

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
  public function prepareRow(Row $row) {
    // The source properties can be added or modified in prepareRow().
    if (!$row->getIdMap() || $row->needsUpdate() || $this->aboveHighwater($row) || $this->rowChanged($row)) {
      $created = $row->getSourceProperty('createDate');
      $created_timestamp = strtotime($created);
      $row->setSourceProperty('created', $created_timestamp);
      $changed = $row->getSourceProperty('updateDate');
      $changed_timestamp = strtotime($changed);
      $row->setSourceProperty('changed', $changed_timestamp);
    }
    return parent::prepareRow($row);
  }

}
