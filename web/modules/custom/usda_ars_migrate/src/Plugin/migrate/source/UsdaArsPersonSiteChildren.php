<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\Core\Database\Query\Condition;
use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;

/**
 * Defines UsdaArsPersonSiteChildren migrate source plugin.
 *
 * This annotation tells Drupal that the name of the MigrateSource plugin
 * implemented by this class is "usda_ars_person_site_children". This is the name
 * that the migration configuration references with the source "plugin" key.
 *
 * @MigrateSource(
 *   id = "usda_ars_person_site_children",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsPersonSiteChildren extends UsdaArsSource {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('cmsContent', 'c');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->innerJoin('umbracoNode', 'n', 'n.id = c.nodeId');
    $query->innerJoin('cmsDocument', 'd', 'd.nodeId = c.nodeId');
    // Add the parent tables.
    $query->innerJoin('umbracoNode', 'pn', 'pn.id = n.parentID');
    $query->innerJoin('cmsContent', 'pc', 'pn.id = pc.nodeId');
    $query->innerJoin('cmsContentType', 'pct', 'pct.nodeId = pc.contentType');
    $query->innerJoin('cmsDocument', 'pd', 'pd.nodeId = pc.nodeId');
    // Add grandparent tables.
    $query->innerJoin('umbracoNode', 'gpn', 'gpn.id = pn.parentID');
    $query->innerJoin('cmsContent', 'gpc', 'gpn.id = gpc.nodeId');
    $query->innerJoin('cmsContentType', 'gpct', 'gpct.nodeId = gpc.contentType');
    $query->innerJoin('cmsDocument', 'gpd', 'gpd.nodeId = gpc.nodeId');

    $query->addField('c', 'nodeId', 'nodeId');
    $query->addField('n', 'text', 'nodeName');
    $query->addField('d', 'updateDate', 'updateDate');
    $query->addField('ct', 'alias', 'child_node_type');
    $query->addField('pct', 'alias', 'parent_type');
    $query->addField('gpct', 'alias', 'grandparent_type');
    $query->fields('n', ['nodeUser','sortOrder', 'createDate', 'parentID', 'level', 'path']);
    $query->addField('gpc', 'nodeId', 'grandparentID');
    $query->condition('ct.alias', ['SiteStandardWebpage', 'StandardWebpage', 'Standardcolumnedwebpage'], 'IN');
    $query->condition('d.published', 1);
    // Parent/grandparent has to be published as well.
    $query->condition('pd.published', 1);
    $query->condition('gpd.published', 1);
    // Test Nodes:
    //$query->condition('c.nodeId', [237498], 'IN');
    // Add parent/grandparent condition.
    $or_condition = new Condition('OR');
    $or_condition->condition('pct.alias', 'PersonSite');
    $or_condition->condition('gpct.alias', 'PersonSite');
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
      $created = $row->getSourceProperty('createDate');
      $created_timestamp = strtotime($created);
      $row->setSourceProperty('created', $created_timestamp);
      $changed = $row->getSourceProperty('updateDate');
      $changed_timestamp = strtotime($changed);
      $row->setSourceProperty('changed', $changed_timestamp);
      // The row has not been imported yet.
      // We have to check because the function prepareRow() called for each row
      // in each migration batch POST request.
      $properties = $this->umbracoDbQueryService->getNodeProperties($row->getSourceProperty('nodeId'));
      // Node URL, if set.
      $node_url = $properties['umbracoUrlName']->dataNvarchar;
      if (!empty($node_url)) {
        $row->setSourceProperty('node_url', $node_url);
      }
      $mode_code = $properties['modeCode']->dataNvarchar;
      if (!empty($mode_code)) {
        $row->setSourceProperty('modeCode', $mode_code);
      }
      $child_node_type = $row->getSourceProperty('child_node_type');
      $body = $properties['bodyText']->dataNtext;
      if ($child_node_type == 'Standardcolumnedwebpage' && $body[0] == '{') {
        $body = $this->decodeBodyColumnedText($body);
      }
      if (empty($body) || $body == '<div class="Section1"></div>') {
        $body = '';
      }
      $body_columned_text = $properties['bodyColumnedText']->dataNtext;
      if (!empty($body_columned_text)) {
        $html = $this->decodeBodyColumnedText($body_columned_text);
        if (!empty($html)) {
          $body .= $html;
        }
      }
      if (!empty($body)) {
        $row->setSourceProperty('body', $body);
      }
      $htmlCode = $properties['htmlCode']->dataNtext;
      if (!empty($htmlCode)) {
        $row->setSourceProperty('htmlCode', $htmlCode);
      }
      // Person Site reference:
      if ($row->getSourceProperty('parent_type') == 'PersonSite') {
        $row->setSourceProperty('personID', $row->getSourceProperty('parentID'));
      } else {
        $row->setSourceProperty('personID', $row->getSourceProperty('grandparentID'));
      }
      // SEO fields.
      $this->addSeoProperties($properties, $row);
    }
    return parent::prepareRow($row);
  }

}
