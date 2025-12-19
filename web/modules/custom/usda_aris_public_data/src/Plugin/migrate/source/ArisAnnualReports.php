<?php

namespace Drupal\usda_aris_public_data\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;
use Drupal\usda_ars_migrate\Plugin\migrate\source\UsdaArsSource;

/**
 * Defines ARIS Annual Reports source plugin.
 *
 * @MigrateSource(
 *   id = "usda_aris_annual_reports",
 *   source_module = "usda_aris_public_data"
 * )
 */
class ArisAnnualReports extends UsdaArsSource {

    /**
     * {@inheritdoc}
     */
    public function query() {
      $query = $this->select('AnnualReports', 'ar');
      // The fields to be sent to Solr.
      $query->addField('ar', 'ReportId', 'ar_report_id');
      $query->addField('ar', 'NP_Code', 'ar_nat_program');
      $query->addField('ar', 'Accn_no', 'ar_project_id');
      $query->addField('ar', 'Year', 'ar_report_year');
      $query->addField('ar', 'ProgressReport', 'ar_progress_report');
      $query->addField('ar', 'Review_Publications', 'ar_review_pubs');
      $query->groupBy('ReportId');
      $query->groupBy('NP_Code');
      $query->groupBy('Accn_no');
      $query->groupBy('Year');
      $query->groupBy('ProgressReport');
      $query->groupBy('Review_Publications');
      $query->orderBy('Accn_no', 'DESC');
      $query->orderBy('Year', 'DESC');
      return $query;
    }

    /**
     * {@inheritdoc}
     */
    public function fields() {
        $fields = [
          'ar_report_id' =>
            ['label' => $this->t('Annual Report ID'),
              'type' => 'string'],
          'ar_nat_program' =>
            ['label' => $this->t('National Program'),
              'type' => 'integer'],
          'ar_project_id' =>
            ['label' => $this->t('Project ID'),
              'type' => 'integer'],
          'ar_report_year' =>
            ['label' => $this->t('Annual Report Year'),
             'type' => 'integer',
            ],
          'ar_progress_report' =>
            ['label' => $this->t('Progress Report'),
              'type' => 'string'],
          'ar_review_pubs' =>
            ['label' => $this->t('Review Publications'),
              'type' => 'integer',
              'multivalued' => TRUE,
              'action' => 'explode',
              'separator' => ','],
          'ar_accomplishments' =>
            ['label' => $this->t('Accomplishments'),
              'type' => 'string',
              'multivalued' => TRUE,],
          'aris_source_plugin_id' =>
            ['label' => $this->t('ARIS Data Source Plugin ID'),
              'type' => 'string'],
        ];
        return $fields;
    }

    /**
     * {@inheritdoc}
     */
    public function getIds() {
        return [
          'ar_report_id' => [
            'type' => 'string',
            'table_column' => 'ReportId',
          ],
        ];
    }

  /**
   * Retrieves values for multivalued fields.
   *
   * @param string $ar_id
   * @param string $field
   *
   * @return array
   */
  public function getMultivaluedFieldValues(string $ar_id, string $field): array {
    if ($field != 'ar_accomplishments'){
      return [];
    }
    return $this->getAccomplishments($ar_id);
  }

  /**
   * Gets Accomplishments for Annual Report ID.
   *
   * @param string $ar_id
   *   The Annual Report ID, as 'Project_ID:Year'.
   *
   * @return array
   *   The Accomplishments.
   */
  private function getAccomplishments(string $ar_id): array {
    list($ar_project_id, $ar_year) = explode(':', $ar_id);
    $query = $this->select('AnnualReports', 'ar');
    $query->addField('ar', 'Accomplishments', 'ar_accomplishments');
    $query->addField('ar', 'Accomp_no', 'ar_accomp_num');
    $query->condition('ar.Accn_no', $ar_project_id);
    $query->condition('ar.Year', $ar_year);
    $query->orderBy('ar.Accomp_no');
    $raw_data = $query->execute()->fetchAll();
    $data = [];
    foreach ($raw_data as $row) {
      if (!empty($row['ar_accomplishments'])) {
        $data[] = $row['ar_accomp_num'] . '. ' . $row['ar_accomplishments'];
      }
    }
    return $data;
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
        $migration_id = $this->migration->id();
        $ar_id = $row->getSourceProperty('ar_report_id');
        $report_item_id = 'aris:'. $migration_id . '/ar_report_id/' . $ar_id;
        $row->setSourceProperty('report_item_id', $report_item_id);
        // Updated timestamp:
        $date_last_mod = time();
        $row->setSourceProperty('changed', $date_last_mod);
      }
        return parent::prepareRow($row);
    }

}
