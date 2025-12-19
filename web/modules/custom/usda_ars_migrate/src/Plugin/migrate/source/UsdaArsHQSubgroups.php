<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\Core\Database\Query\Condition;
use Drupal\migrate\Row;

/**
 * Defines UsdaArsHQSubgroups migrate source plugin.
 *
 * This annotation tells Drupal that the name of the MigrateSource plugin
 * implemented by this class is "usda_ars_hq_subgroups". This is the name
 * that the migration configuration references with the source "plugin" key.
 *
 * @MigrateSource(
 *   id = "usda_ars_hq_subgroups",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsHQSubgroups extends UsdaArsSource {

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
    $query->condition('ct.alias', ['Subsite', 'NationalProgramMain', 'NationalProgramGroup', 'NationalProgram'], 'IN');
    $query->condition('c.nodeId', [239727, 239729, 239725, 239723, 239731, 241470], 'NOT IN');
    // Parent has to be published as well.
    $or_condition = new Condition('OR');
    $or_condition->condition('pd.published', 1);
    // NationalProgramMain has ParentID == -1, so published == NULL
    $or_condition->isNull('pd.published');
    $query->condition($or_condition);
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
      $nodeId = $row->getSourceProperty('nodeId');
      if ($nodeId == 31699) {
        $row->setSourceProperty('parentID', 1075);
        $row->setSourceProperty('parent_type', 'Homepage');
      }
    }
    return parent::prepareRow($row);
  }

}
