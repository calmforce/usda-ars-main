<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\migrate\Row;

/**
 * Defines UsdaArsTopSiteOfficePages migrate source plugin.
 *
 * This annotation tells Drupal that the name of the MigrateSource plugin
 * implemented by this class is "usda_ars_top_site_pages". This is the name
 * that the migration configuration references with the source "plugin" key.
 *
 * @MigrateSource(
 *   id = "usda_ars_top_site_pages",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsTopSiteOfficePages extends UsdaArsSource {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('cmsContent', 'c');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->innerJoin('umbracoNode', 'n', 'n.id = c.nodeId');
    $query->innerJoin('cmsDocument', 'd', 'd.nodeId = c.nodeId');
    $query->addField('ct', 'alias', 'ContentType');
    $query->addField('c', 'nodeId', 'nodeId');
    $query->addField('n', 'text', 'nodeName');
    $query->addField('d', 'updateDate', 'updateDate');
    $query->fields('n', ['nodeUser', 'sortOrder', 'createDate', 'parentID', 'level', 'path']);
    $query->condition('ct.alias', ['Homepage', 'Subsite', 'NationalProgramMain', 'NationalProgramGroup', 'NationalProgram'], 'IN');
    $query->condition('d.published', 1);
    // Removing AFM Divisions.
    $query->condition('c.nodeId', [239727, 239729, 239725, 239723, 239731, 241470], 'NOT IN');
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
   */
  public function prepareRow(Row $row) {
    // The source properties can be added or modified in prepareRow().
    if (!$row->getIdMap() || $row->needsUpdate() || $this->aboveHighwater($row) || $this->rowChanged($row)) {
      $datetime = $row->getSourceProperty('updateDate');
      $timestamp = strtotime($datetime);
      $row->setSourceProperty('datetime', $timestamp);
      $node_id = $row->getSourceProperty('nodeId');
      $properties = $this->umbracoDbQueryService->getNodeProperties($node_id);
      if(!empty($properties['bodyText'])) {
        $body = $properties['bodyText']->dataNtext;
        if (!empty($body)) {
          $row->setSourceProperty('body', $body);
        }
      }
      if (!empty($properties['htmlCode'])) {
        $htmlCode = $properties['htmlCode']->dataNtext;
        $row->setSourceProperty('htmlCode', $htmlCode);
      }
      // Node URL, if set.
      $node_url = $properties['umbracoUrlName']->dataNvarchar;
      if (!empty($node_url)) {
        $row->setSourceProperty('node_url', $node_url);
      }
      if (!empty($properties['npCode'])) {
        $np_code = $properties['npCode']->dataNvarchar;
        if (!empty($np_code)) {
          $row->setSourceProperty('np_code', $np_code);
        }
      }
      if (!empty($properties['modeCode'])) {
        $mode_code = $properties['modeCode']->dataNvarchar;
      }
      if (empty($mode_code)) {
        $mode_code = $this->lookUpModeCode((int) $node_id);
      }
      if (!empty($mode_code)) {
        $row->setSourceProperty('modeCode', $mode_code);
        // Data from ARIS DB.
        $location_properties = $this->arisDbQueryService->getLocationProperties($mode_code);
        if ($location_properties) {
          $row->setSourceProperty('research_leader', $location_properties->RL_FIRST_NAME . ' ' . $location_properties->RL_LAST_NAME);
          $row->setSourceProperty('rl_title', ucwords(strtolower($location_properties->RL_TITLE)));
          $row->setSourceProperty('phone', $location_properties->RL_PHONE);
          $row->setSourceProperty('fax', $location_properties->RL_FAX);
          $row->setSourceProperty('email', $location_properties->RL_EMAIL);
          $row->setSourceProperty('facility_name', $location_properties->FACILITY_NAME);
          $row->setSourceProperty('add_line_1', $location_properties->ADD_LINE_1);
          $row->setSourceProperty('add_line_2', $location_properties->ADD_LINE_2);
          $row->setSourceProperty('city', $location_properties->CITY);
          $row->setSourceProperty('state_code', $location_properties->STATE_CODE);
          $row->setSourceProperty('postal_code', $location_properties->POSTAL_CODE);
          $row->setSourceProperty('country_code', $location_properties->COUNTRY_CODE);
          $row->setSourceProperty('mission_statement', $location_properties->MISSION_STATEMENT);
        }
      }
      $level = $row->getSourceProperty('level');
      $type = $row->getSourceProperty('ContentType');
      if ((empty($mode_code) && !empty($body)) || ($level == 3 && $type == 'Subsite')) {
          $row->setSourceProperty('layout', 'hq_office_content_layout');
      }
      // SEO fields.
      $this->addSeoProperties($properties, $row);
    }

    return parent::prepareRow($row);
  }

  /**
   * Getting ModeCode for an Office via lookup table.
   *
   * @param int $node_id
   *   The Node ID.
   *
   * @return string|null
   *   ModeCode if successful, NULL otherwise.
   */
  protected function lookUpModeCode(int $node_id) {
    $modecode_map = [
      239721 => '03-00-00-00',
      239727 => '03-17-00-00',
      239729 => '03-18-00-00',
      239725 => '03-10-00-00',
      239723 => '03-05-00-00',
      239731 => '03-28-00-00',
      241470 => '03-01-10-00',
      8107   => '04-04-00-00',
      130729 => '02-10-00-00',
      130738 => '01-01-10-00',
      130739 => '01-01-20-00',
      2133   => '04-10-00-00',
      2220   => '04-02-00-00',
    ];
    if (in_array($node_id, array_keys($modecode_map))) {
      return $modecode_map[$node_id];
    }
    else {
      return NULL;
    }

  }

}
