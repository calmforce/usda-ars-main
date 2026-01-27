<?php

namespace Drupal\usda_aris_public_data\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;
use Drupal\usda_ars_migrate\Plugin\migrate\source\UsdaArsSource;

/**
 * Defines ARIS Publications source plugin.
 *
 * @MigrateSource(
 *   id = "usda_aris_data_projects_update",
 *   source_module = "usda_aris_public_data"
 * )
 */
class ArisProjectsUpdate extends UsdaArsSource {

    /**
     * {@inheritdoc}
     */
    public function query() {
      $query = $this->select('w_clean_projects_all', 'prj');
      $query->leftJoin('A416_MAIN', 'm', "m.ACCN_NO = prj.ACCN_NO");
      $query->leftJoin('v_locations', 'loc', 'loc.modecode_1 = prj.modecode_1 AND loc.modecode_2 = prj.modecode_2 AND loc.modecode_3 = prj.modecode_3 AND loc.modecode_4 = prj.modecode_4');
      $query->leftJoin('V_PROJECT_TEAM', 't', "t.ACCN_NO = prj.ACCN_NO AND t.PRIME_INDICATOR = 'P'");
      $query->leftJoin('AETS_Agreements', 'a', "a.ACCN_NO = prj.ACCN_NO");
      $query->leftJoin('REF_ETS_RECIPIENT', 'r', "r.RECIPIENT_CODE = a.RECIPIENT_CODE");
      $query->addField('prj', 'ACCN_NO', 'prj_project_id');
      // Include DATE_LAST_MOD from main for high-water cutoff and changed value.
      $query->addField('m', 'DATE_LAST_MOD', 'prj_date_last_mod');
      $query->addField('prj', 'START_DATE', 'prj_start_date');
      $query->addField('prj', 'TERM_DATE', 'prj_end_date');
      $query->addField('prj', 'PRJ_TITLE', 'prj_title');
      $query->addField('prj', 'PRJ_TYPE', 'prj_type');
      $query->addField('prj', 'ProjectNumber', 'prj_number');
      $query->addField('prj', 'OBJECTIVE', 'prj_objective');
      $query->addField('prj', 'APPROACH', 'prj_approach');
      $query->addField('prj', 'STATUS_CODE', 'prj_status');
      $query->addField('loc', 'STATE_CODE', 'prj_state');
      $query->addField('loc', 'city', 'prj_city');
      $query->addField('loc', 'Web_Label', 'prj_loc_name');
      $query->addField('t', 'PERSONID', 'prj_leader');
      $query->addExpression("t.[perlname] + ', ' + t.[perfname]", 'prj_leader_name');
      $query->addExpression("r.[RECIPIENT_NAME] + ', ' + ISNULL(r.[CITY_NAME],'') + ', '+ ISNULL(r.[STATE_NAME], '')", 'prj_collaborator');
      $query->addExpression("RIGHT('00'+CAST(prj.[modecode_1] AS VARCHAR(2)),2) + '-' + RIGHT('00'+CAST(prj.[modecode_2] AS VARCHAR(2)),2) + '-' + RIGHT('00'+CAST(prj.[modecode_3] AS VARCHAR(2)),2) + '-' + RIGHT('00'+CAST(prj.[modecode_4] AS VARCHAR(2)),2)", 'prj_modecode');
      $query->addExpression("RIGHT('00'+CAST(loc.[modecode_1] AS VARCHAR(2)),2) + RIGHT('00'+CAST(loc.[modecode_2] AS VARCHAR(2)),2) + RIGHT('00'+CAST(loc.[modecode_3] AS VARCHAR(2)),2) + RIGHT('00'+CAST(loc.[modecode_4] AS VARCHAR(2)),2)", 'prj_loc_modecode');

      // Provide SQL-level synthetic high-water so core can ORDER BY it.
      // prj_highwater = epoch_seconds(prj_date_last_mod) * 1,000,000 + ACCN_NO
      $query->addExpression(
        "CAST(DATEDIFF(second, '1970-01-01', m.[DATE_LAST_MOD]) AS BIGINT) * 1000000 + CAST(prj.[ACCN_NO] AS BIGINT)",
        'prj_highwater'
      );

      // Enable core high-water behavior by ensuring not-null date and
      // deterministic ordering (date then id).
      $query->isNotNull('m.DATE_LAST_MOD');

      // Apply cutoff based on Search API max(changed), optionally combined
      // with migrate last-imported per admin setting.
      $index_id = $this->configuration['constants']['index_id'] ?? 'aris_public_data';
      $datasource = $this->configuration['constants']['datasource'] ?? 'aris:aris_projects';
      $initial_migration = $this->configuration['constants']['initial_migration'] ?? NULL;
      $cutoff_sec = $this->getFixedCutoff($index_id, $datasource, $initial_migration);
      if ($cutoff_sec !== NULL) {
        $formatted = date('Y-m-d H:i:s', $cutoff_sec);
        $query->condition('m.DATE_LAST_MOD', $formatted, '>');
        \Drupal::logger('usda_aris_public_data')->notice('Projects update cutoff applied: DATE_LAST_MOD > @cutoff (effective seconds)', [
          '@cutoff' => $formatted,
        ]);
      }

      // Compute and store the target max highwater for this run once so
      // the subscriber can detect the last row on POST_ROW_SAVE.
      try {
        $target_key = 'usda_aris_public_data.run_max_highwater.' . $this->migration->id();
        if (\Drupal::state()->get($target_key) === NULL) {
          $maxq = $this->select('w_clean_projects_all', 'prj2');
          $maxq->leftJoin('A416_MAIN', 'm2', 'm2.ACCN_NO = prj2.ACCN_NO');
          $maxq->isNotNull('m2.DATE_LAST_MOD');
          if ($cutoff_sec !== NULL) {
            $maxq->condition('m2.DATE_LAST_MOD', date('Y-m-d H:i:s', $cutoff_sec), '>');
          }
          $maxq->addExpression(
            "MAX(CAST(DATEDIFF(second, '1970-01-01', m2.[DATE_LAST_MOD]) AS BIGINT) * 1000000 + CAST(prj2.[ACCN_NO] AS BIGINT))",
            'max_hw'
          );
          $max_hw = $maxq->execute()->fetchField();
          if ($max_hw !== FALSE && $max_hw !== NULL) {
            \Drupal::state()->set($target_key, (int) $max_hw);
          }
        }
      }
      catch (\Exception $e) {
        \Drupal::logger('usda_aris_public_data')->error('Failed to compute run max highwater for Projects: @msg', ['@msg' => $e->getMessage()]);
      }

      $query->orderBy('m.DATE_LAST_MOD', 'ASC');
      $query->orderBy('prj.ACCN_NO', 'ASC');

      return $query;
    }

    /**
     * {@inheritdoc}
     */
    public function fields() {
        $fields = [
          'prj_project_id' =>
            ['label' => $this->t('Project ID'),
              'type' => 'integer'],
          'prj_type' =>
            ['label' => $this->t('Project Type'),
              'type' => 'string'],
          'prj_type_label' =>
            ['label' => $this->t('Project Type Label'),
             'type' => 'string',
             'lookup' => TRUE,
             'key_field' => 'prj_type',
            ],
          'prj_modecode' =>
            ['label' => $this->t('Project MODECODE'),
              'type' => 'string'],
          'prj_loc_modecode' =>
            ['label' => $this->t('Project Location MODECODE'),
              'type' => 'string'],
          'prj_title' =>
            ['label' => $this->t('Project Title'),
              'type' => 'string'],
          'prj_number' =>
            ['label' => $this->t('Project Number'),
              'type' => 'string'],
          'prj_objective' =>
            ['label' => $this->t('Objective'),
              'type' => 'string'],
          'prj_approach' =>
            ['label' => $this->t('Approach'),
              'type' => 'string'],
          'prj_state' =>
            ['label' => $this->t('Project State Code'),
             'type' => 'string'],
          'prj_state_name' =>
            ['label' => $this->t('Project State Name'),
             'type' => 'string',
             'lookup' => TRUE,
             'key_field' => 'prj_state',
            ],
          'prj_loc_name' =>
            ['label' => $this->t('Project Location Name'),
             'type' => 'string'],
          'prj_city' =>
            ['label' => $this->t('Project City'),
             'type' => 'string'],
          'prj_status' =>
            ['label' => $this->t('Project Status'),
              'type' => 'string'],
          'prj_status_label' =>
            ['label' => $this->t('Project Status Label'),
             'type' => 'string',
             'lookup' => TRUE,
             'key_field' => 'prj_status',
            ],
          'prj_start_date' =>
            ['label' => $this->t('Start Date'),
              'type' => 'date'],
          'prj_end_date' =>
            ['label' => $this->t('End Date'),
              'type' => 'date'],
          'prj_leader' =>
            ['label' => $this->t('Principal Investigator ID'),
             'type' => 'string'],
          'prj_leader_name' =>
            ['label' => $this->t('Principal Investigator Name'),
             'type' => 'string'],
          'prj_team' =>
            ['label' => $this->t('Project Team'),
              'type' => 'integer',
              'multivalued' => TRUE],
          'prj_team_names' =>
            ['label' => $this->t('Project Team Names'),
             'type' => 'string',
             'multivalued' => TRUE],
          'prj_nat_programs' =>
            ['label' => $this->t('National Programs'),
              'type' => 'integer',
              'multivalued' => TRUE],
          'prj_nat_programs_names' =>
            ['label' => $this->t('National Programs Names'),
              'type' => 'string',
              'multivalued' => TRUE],
          'prj_soi_codes' =>
            ['label' => $this->t('SOI Codes'),
              'type' => 'integer',
              'multivalued' => TRUE],
          'prj_soi_labels' =>
            ['label' => $this->t('SOI Labels'),
              'type' => 'string',
              'multivalued' => TRUE],
          'prj_collaborator' =>
            ['label' => $this->t('Project Collaborator'),
             'type' => 'string'],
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
            'prj_project_id' => [
                'type' => 'integer',
                'table_column' => 'prj.ACCN_NO',
            ],
        ];
    }

  /**
   * Retrieves values for multivalued fields.
   *
   * @param int $prj_id
   * @param string $field
   *
   * @return array
   */
    public function getMultivaluedFieldValues(int $prj_id, string $field): array {
      if (!in_array($field, ['prj_team', 'prj_team_names', 'prj_nat_programs', 'prj_nat_programs_names', 'prj_soi_codes', 'prj_soi_labels'])) {
        return [];
      }
      if ($field == 'prj_team') {
        return $this->getProjectTeam($prj_id);
      }
      elseif ($field == 'prj_team_names') {
        return $this->getProjectTeamNames($prj_id);
      }
      elseif (in_array($field, ['prj_nat_programs', 'prj_nat_programs_names'])) {
        return $this->getNatPrograms($prj_id, $field);
      }
      elseif ($field == 'prj_soi_codes') {
        return $this->getSoiCodes($prj_id);
      }
      else {
        return $this->getSoiLabels($prj_id);
      }
    }

  /**
   * @param int $prj_id
   *   The Project ID.
   *
   * @return array
   *   The project team Person IDs.
   */
    private function getProjectTeam(int $prj_id): array {
      $query = $this->select('V_PROJECT_TEAM', 'pt');
      $query->addField('pt', 'PERSONID', 'person_id');
      $query->condition('pt.ACCN_NO', $prj_id);
      // The Team includes Primary Investigator, so we will have just one view
      // for all person's projects.
      $raw_data = $query->execute()->fetchAll();
      if (!empty($raw_data)) {
        $data = [];
        foreach ($raw_data as $row) {
          $data[] = $row['person_id'];
        }
        return $data;
      }
      return [];
    }

  /**
   * @param int $prj_id
   *   The Project ID.
   *
   * @return array
   *   The project team Person IDs.
   */
  private function getProjectTeamNames(int $prj_id): array {
    $query = $this->select('V_PROJECT_TEAM', 'pt');
    $query->addField('pt', 'perlname', 'person_last_name');
    $query->addField('pt', 'perfname', 'person_first_name');
    $query->addField('pt', 'PERSONID', 'person_id');
    $query->condition('pt.ACCN_NO', $prj_id);
    // The Team Names excludes Primary Investigator, we have PI Name as
    // a separate field.
    $query->condition('pt.PRIME_INDICATOR','P', '<>');
    $query->orderBy('pt.perlname');
    $raw_data = $query->execute()->fetchAll();
    if (!empty($raw_data)) {
      $data = [];
      foreach ($raw_data as $row) {
        $person_id = $row['person_id'];
        $person_name = $row['person_last_name'] . ', ' . $row['person_first_name'];
        $data[] = $person_name . '|' . $person_id;
      }
      return $data;
    }
    return [];
  }

  /**
   * Gets National Programs for Project ID.
   *
   * @param int $prj_id
   *   The Project ID.
   *
   * @return array
   *   The national programs.
   */
  private function getNatPrograms(int $prj_id, $field): array {

    static $nat_programs_names;

    if ($field == 'prj_nat_programs_names' && isset($nat_programs_names[$prj_id])) {
      return $nat_programs_names[$prj_id];
    }

    $query = $this->select('A416_NATIONAL_PROGRAM', 'np1');
    $query->innerJoin('REF_NATIONAL_PROGRAM', 'np2', 'np1.NP_CODE = np2.NP_CODE');
    $query->addField('np1', 'NP_CODE', 'prj_np_code');
    $query->addField('np2', 'SHORT_DESC', 'prj_np_name');
    $query->condition('np1.ACCN_NO', $prj_id);
    $raw_data = $query->execute()->fetchAll();
    $data = [];
    foreach ($raw_data as $row) {
      if (!empty($row['prj_np_code'])) {
        $data[] = $row['prj_np_code'];
        if (!empty($row['prj_np_name'])) {
          $nat_programs_names[$prj_id][] = $row['prj_np_name'] . ' (' . $row['prj_np_code'] . ')';
        }
      }
    }

    return $data;
  }

  /**
   * Gets Subjects of Investigation Codes (SOI) for Project ID.
   *
   * @param int $prj_id
   *   The Project ID.
   *
   * @return array
   *   The SOIs.
   */
  private function getSoiCodes(int $prj_id): array {
    $query = $this->select('v_nps_SOI', 'soi');
    $query->addField('soi', 'SOI_CODE', 'prj_soi_code');
    $query->condition('soi.ACCN_NO', $prj_id);
    $query->orderBy('SOI_PERCENT', 'DESC');
    $raw_data = $query->execute()->fetchAll();
    $data = [];
    if (!empty($raw_data)) {
      foreach ($raw_data as $row) {
        $data[] = $row['prj_soi_code'];
      }
    }
    return $data;
  }

  /**
   * Gets Subjects of Investigation Labels (SOI Labels) for Project ID.
   *
   * @param int $prj_id
   *   The Project ID.
   *
   * @return array
   *   The SOI Labels.
   */
  private function getSoiLabels(int $prj_id): array {
    $soi_codes = $this->getSoiCodes($prj_id);
    $data = [];
    if (!empty($soi_codes)) {
      $query = $this->select('REF_SOI_METADATA', 'soi');
      $query->addField('soi', 'PLAIN_LANGUAGE', 'soi_label');
      $query->condition('soi.SOI_CODE', $soi_codes, 'IN');
      $raw_data = $query->execute()->fetchAll();
      if (!empty($raw_data)) {
        foreach ($raw_data as $row) {
          $data[] = $row['soi_label'];
        }
      }
    }
    return  $data;
  }

  /**
   * Retrieves values for LookUp fields.
   *
   * @param string $field
   *   The field name.
   *
   * @return array
   *   The map.
   */
  public function getLookUpFieldMap(string $field): array {
    if (!in_array($field, ['prj_status_label', 'prj_type_label', 'prj_state_name'])) {
      return [];
    }
    if ($field == 'prj_status_label') {
      return [
        'A' => 'Active',
        'E' => 'Terminated',
        'X' => 'Expired',
      ];
    }
    elseif ($field == 'prj_type_label') {
      return [
        'A' => 'Cooperative Agreement',
        'B' => 'Standard Cooperative Agreement',
        'C' => 'Cooperative Research and Development Agreement',
        'D' => 'In-House Appropriated',
        'G' => 'Grant',
        'H' => 'Material Transfer Research Agreement',
        'I' => 'Interagency Reimbursable Agreement',
        'J' => 'Research Support Agreement',
        'K' => 'Other Discretionary Funding',
        'L' => 'Cross Location',
        'M' => 'Memorandum of Understanding',
        'N' => 'Non-Funded Cooperative Agreement',
        'O' => 'Outgoing Interagency Agreement',
        'P' => 'PL-480 Agreement',
        'Q' => 'General Cooperative Agreement',
        'R' => 'Reimbursable Cooperative Agreement',
        'S' => 'Non-Assistance Cooperative Agreement',
        'T' => 'Trust Fund Cooperative Agreement',
        'V' => 'Inhouse Mandatory Funding',
        'X' => 'Other',
        'Y' => 'Contract',
      ];
    }
    else {
      return [
        'AL' => 'Alabama',
        'AK' => 'Alaska',
        'AZ' => 'Arizona',
        'AR' => 'Arkansas',
        'CA' => 'California',
        'CO' => 'Colorado',
        'CT' => 'Connecticut',
        'DE' => 'Delaware',
        'FL' => 'Florida',
        'GA' => 'Georgia',
        'HI' => 'Hawaii',
        'ID' => 'Idaho',
        'IL' => 'Illinois',
        'IN' => 'Indiana',
        'IA' => 'Iowa',
        'KS' => 'Kansas',
        'KY' => 'Kentucky',
        'LA' => 'Louisiana',
        'ME' => 'Maine',
        'MD' => 'Maryland',
        'MA' => 'Massachusetts',
        'MI' => 'Michigan',
        'MN' => 'Minnesota',
        'MS' => 'Mississippi',
        'MO' => 'Missouri',
        'MT' => 'Montana',
        'NE' => 'Nebraska',
        'NV' => 'Nevada',
        'NH' => 'New Hampshire',
        'NJ' => 'New Jersey',
        'NM' => 'New Mexico',
        'NY' => 'New York',
        'NC' => 'North Carolina',
        'ND' => 'North Dakota',
        'OH' => 'Ohio',
        'OK' => 'Oklahoma',
        'OR' => 'Oregon',
        'PA' => 'Pennsylvania',
        'RI' => 'Rhode Island',
        'SC' => 'South Carolina',
        'SD' => 'South Dakota',
        'TN' => 'Tennessee',
        'TX' => 'Texas',
        'UT' => 'Utah',
        'VT' => 'Vermont',
        'VA' => 'Virginia',
        'WA' => 'Washington',
        'WV' => 'West Virginia',
        'WI' => 'Wisconsin',
        'WY' => 'Wyoming',
        'DC' => 'District of Columbia',
        'AS' => 'American Samoa',
        'GU' => 'Guam',
        'MP' => 'Northern Mariana Islands',
        'PR' => 'Puerto Rico',
        'UM' => 'United States Minor Outlying Islands',
        'VI' => 'Virgin Islands, U.S.',
      ];
    }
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
        $datasource = $this->configuration['constants']['datasource'] ?? 'aris:aris_projects';
        $prj_id = $row->getSourceProperty('prj_project_id');
        // Ensure item_id prefix aligns with datasource to update existing rows.
        $project_item_id = $datasource . '/prj_project_id/' . $prj_id;
        $row->setSourceProperty('project_item_id', $project_item_id);
        // Updated timestamp (DATE_LAST_MOD is guaranteed NOT NULL by query()).
        $date_last_mod = (int) strtotime($row->getSourceProperty('prj_date_last_mod'));
        $row->setSourceProperty('changed', (int) $date_last_mod);

        // Synthetic high-water to avoid ties when many rows share exact
        // DATE_LAST_MOD. Compose from timestamp and the unique id.
        // Multiply to keep ordering numeric and strictly increasing.
        $highwater = ((int) $date_last_mod) * 1000000 + (int) $prj_id;
        $row->setSourceProperty('prj_highwater', $highwater);
      }
        return parent::prepareRow($row);
    }

}
