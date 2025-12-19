<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;
use Drupal\Core\Database\Query\Condition;
use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;

/**
 * Defines Locations Update source plugin.
 *
 * @MigrateSource(
 *   id = "usda_ars_locations_update",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsLocationsUpdate extends UsdaArsSource {

    /**
     * {@inheritdoc}
     */
    public function query() {
      $query = $this->select('cmsContent', 'c');
      $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
      $query->innerJoin('umbracoNode', 'n', 'n.id = c.nodeId');
      $query->innerJoin('cmsDocument', 'd', 'd.nodeId = c.nodeId');
      $query->leftJoin('umbracoNode', 'pn', 'pn.id = n.parentID');
      $query->leftJoin('cmsDocument', 'pd', 'pd.nodeId = pn.id');
      $query->addField('c', 'nodeId', 'nodeId');
      $query->addField('ct', 'alias', 'location_type');
      $query->fields('n', ['parentID', 'level']);
      $query->condition('ct.alias', ['Area', 'City', 'ResearchUnit'], 'IN');
      $query->condition('d.published', 1);
      $query->condition('pd.published', 1);
      $query->orderBy('n.level', 'ASC');
      return $query;
    }

    /**
     * {@inheritdoc}
     */
    public function fields() {
      $fields = [
        'nodeId' => $this->t('Node ID'),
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
        $properties = $this->umbracoDbQueryService->getNodeProperties($row->getSourceProperty('nodeId'));
        $mode_code = $properties['modeCode']->dataNvarchar;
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
      }
        return parent::prepareRow($row);
    }

    /**
     * {@inheritdoc}
     */
    public function entityTypeId() {
        return 'node';
    }

}
