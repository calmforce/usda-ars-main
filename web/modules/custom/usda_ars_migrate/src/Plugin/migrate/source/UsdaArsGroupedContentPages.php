<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\Core\Database\Query\Condition;
use Drupal\group\Plugin\views\argument\GroupId;
use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate\Row;

/**
 * Defines UsdaArsPersonSitePages migrate source plugin.
 *
 * This annotation tells Drupal that the name of the MigrateSource plugin
 * implemented by this class is "usda_ars_grouped_content_pages". This is the name
 * that the migration configuration references with the source "plugin" key.
 *
 * @MigrateSource(
 *   id = "usda_ars_grouped_content_pages",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsGroupedContentPages extends UsdaArsSource {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('cmsContent', 'c');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->innerJoin('umbracoNode', 'n', 'n.id = c.nodeId');
    $query->innerJoin('cmsDocument', 'd', 'd.nodeId = c.nodeId');
    $query->leftJoin('RecordUrls', 'u', 'u.UmbracoNodeId = c.nodeId');
    // Add the parent tables.
    $query->innerJoin('umbracoNode', 'pn', 'pn.id = n.parentID');
    $query->innerJoin('cmsContent', 'pc', 'pn.id = pc.nodeId');
    $query->innerJoin('cmsContentType', 'pct', 'pct.nodeId = pc.contentType');
    $query->innerJoin('cmsDocument', 'pd', 'pd.nodeId = pc.nodeId');

    $query->addField('c', 'nodeId', 'nodeId');
    $query->addField('n', 'text', 'nodeName');
    $query->addField('d', 'updateDate', 'updateDate');
    $query->addField('ct', 'alias', 'node_type');
    $query->addField('pct', 'alias', 'parent_type');
    $query->fields('n', ['createDate', 'parentID', 'level', 'path']);
    $query->condition('ct.alias', ['PersonSite', 'NewsArticle', 'SiteStandardWebpage', 'StandardWebpage', 'Standardcolumnedwebpage', 'NPProgramInputs', 'NPProgramPlanning', 'NPProgramReports', 'SoftwareItem', 'Research', 'NewsHome'], 'IN');
    $query->condition('d.published', 1);
    // Parent has to be published as well.
    $query->condition('pd.published', 1);
    // Two huge nodes - out.
    $query->condition('c.nodeId', [249016, 244562], 'NOT IN');
    $or_condition = new Condition('OR');
    $or_condition->condition('u.Url', '%/oc/images/photos/%', 'NOT LIKE');
    $or_condition->isNull('u.Url');
    $query->condition($or_condition);
    $query->orderBy('level', 'ASC');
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
   * @throws \Exception
   */
  public function prepareRow(Row $row) {
    // The source properties can be added or modified in prepareRow().
    if (!$row->getIdMap() || $row->needsUpdate() || $this->aboveHighwater($row) || $this->rowChanged($row)) {
      // The row has not been imported yet.
      // We have to check because the function prepareRow() called for each row
      // in each migration batch POST request.
      $created = $row->getSourceProperty('createDate');
      $created_timestamp = strtotime($created);
      $row->setSourceProperty('created', $created_timestamp);
      $changed = $row->getSourceProperty('updateDate');
      $changed_timestamp = strtotime($changed);
      $row->setSourceProperty('changed', $changed_timestamp);
      $node_type = $row->getSourceProperty('node_type');
      if ($node_type == 'NewsArticle' || $node_type == 'NewsHome') {
        $row->setSourceProperty('groupID', 8107);
      }
      else {
        $node_path = $row->getSourceProperty('path');
        $groupID = $this->umbracoDbQueryService->getNodeGroupId($node_path);
        // Assign AFM GroupID to all content that belongs to AFM Divisions.
        if (in_array($groupID, [239727, 239729, 239725, 239723, 239731, 241470])) {
          $groupID = 239721;
        }
        if (!empty($groupID)) {
          $row->setSourceProperty('groupID', $groupID);
        }
        else {
          // Return FALSE to skip the row.
          $msg = sprintf("%s %d" , "No valid Group found for the node", $row->getSourceProperty('nodeId'));
          \Drupal::logger($this->migration->label())->info('Migration Source: @source. Message: @message.',
            [
              '@source' => $this->migration->getPluginId(),
              '@message' => $msg,
            ]);
          return FALSE;
        }
      }
    }
    return parent::prepareRow($row);
  }

}
