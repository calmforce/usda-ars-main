<?php

namespace Drupal\usda_aris_public_data\Plugin\migrate\source;

use Drupal\Core\Database\Query\Condition;
use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;
use Drupal\usda_ars_migrate\Plugin\migrate\source\UsdaArsSource;

/**
 * Defines ARIS Publications source plugin.
 *
 * @MigrateSource(
 *   id = "usda_aris_data_pubs_update",
 *   source_module = "usda_aris_public_data"
 * )
 */
class ArisPublicationsUpdate extends UsdaArsSource {

    /**
     * {@inheritdoc}
     */
    public function query() {
      $query = $this->select('GEN_public_115s', 'pub');
      $query->leftJoin('REF_115_PUB', 'pub_type', 'pub.PUB_TYPE_CODE = pub_type.PUB_TYPE_CODE');
      $query->leftJoin('A115_MAIN', 'main', 'pub.SEQ_NO_115 = main.SEQ_NO_115');
//      $query->addField('pub', 'SEQ_NO_115', 'pub.SEQ_NO_115');
      $query->addField('pub', 'SEQ_NO_115', 'pub_pub_id');
      $query->addField('pub', 'ACCN_NO', 'pub_project_id');
      $query->addField('pub', 'MANUSCRIPT_TITLE', 'pub_title');
      $query->addField('pub', 'citation', 'pub_citation');
      $query->addField('pub', 'DIGITAL_OBJECT_INDICATOR', 'pub_doi');
      $query->addField('pub', 'summary', 'pub_summary');
      $query->addField('pub', 'abstract', 'pub_abstract');
      $query->addField('pub', 'Journal', 'pub_journal');
      $query->addField('pub', 'JOURNAL_CODE', 'pub_journal_code');
      $query->addField('pub', 'REPRINT_URL', 'pub_url');
      $query->addField('pub', 'APPROVAL_DATE', 'pub_approval_date');
      $query->addField('pub', 'JOURNAL_ACCPT_DATE', 'pub_acceptance_date');
      $query->addField('pub', 'JOURNAL_PUB_DATE', 'pub_publication_date');
      $query->addField('pub', 'DATE_ACTIVE', 'pub_date_active');
      $query->addField('main', 'DATE_CREATED', 'pub_date_created');
      $query->addField('main', 'DATE_LAST_MOD', 'pub_date_last_mod');
      $query->addField('pub_type', 'DESCRIPTION', 'pub_type');
      $query->addExpression("RIGHT('00'+CAST(pub.[modecode_1] AS VARCHAR(2)),2) + '-' + RIGHT('00'+CAST(pub.[modecode_2] AS VARCHAR(2)),2) + '-' + RIGHT('00'+CAST(pub.[modecode_3] AS VARCHAR(2)),2) + '-' + RIGHT('00'+CAST(pub.[modecode_4] AS VARCHAR(2)),2)", 'pub_modecode');
      $query->addExpression("RIGHT('00'+CAST(pub.[modecode_1] AS VARCHAR(2)),2) + RIGHT('00'+CAST(pub.[modecode_2] AS VARCHAR(2)),2) + RIGHT('00'+CAST(pub.[modecode_3] AS VARCHAR(2)),2) + RIGHT('00'+CAST(pub.[modecode_4] AS VARCHAR(2)),2)", 'pub_loc_modecode');
      // Provide SQL-level synthetic high-water so core can ORDER BY it.
      // pub_highwater = epoch_seconds(pub_date_last_mod) * 1,000,000 + SEQ_NO_115
      $query->addExpression(
        "CAST(DATEDIFF(second, '1970-01-01', main.[DATE_LAST_MOD]) AS BIGINT) * 1000000 + CAST(pub.[SEQ_NO_115] AS BIGINT)",
        'pub_highwater'
      );
      $query->where('pub.JOURNAL_ACCPT_DATE IS NOT NULL AND pub.JOURNAL_ACCPT_DATE < GETDATE()');
      $query->orderBy('pub.SEQ_NO_115', 'DESC');

      // Enable core high-water behavior by ensuring not-null date and
      // deterministic ordering (date then id).
      $query->isNotNull('main.DATE_LAST_MOD');

      // Apply cutoff based on Search API max(changed), optionally combined
      // with migrate last-imported per admin setting.
      $index_id = $this->configuration['constants']['index_id'] ?? 'aris_public_data';
      $datasource = $this->configuration['constants']['datasource'] ?? 'aris:aris_pubs';
      $initial_migration = $this->configuration['constants']['initial_migration'] ?? NULL;
      $cutoff_sec = $this->getFixedCutoff($index_id, $datasource, $initial_migration);
      if ($cutoff_sec !== NULL) {
        $formatted = date('Y-m-d H:i:s', $cutoff_sec);
        $query->condition('main.DATE_LAST_MOD', $formatted, '>');
        \Drupal::logger('usda_aris_public_data')->notice('Pubs update cutoff applied: DATE_LAST_MOD > @cutoff (effective seconds)', [
          '@cutoff' => $formatted,
        ]);
      }

      // Compute and store the target max highwater for this run once so
      // the subscriber can detect the last row on POST_ROW_SAVE.
      try {
        $target_key = 'usda_aris_public_data.run_max_highwater.' . $this->migration->id();
        if (\Drupal::state()->get($target_key) === NULL) {
          $maxq = $this->select('GEN_public_115s', 'pub2');
          $maxq->leftJoin('A115_MAIN', 'main2', 'pub2.SEQ_NO_115 = main2.SEQ_NO_115');
          $maxq->isNotNull('main2.DATE_LAST_MOD');
          if ($cutoff_sec !== NULL) {
            $maxq->condition('main2.DATE_LAST_MOD', date('Y-m-d H:i:s', $cutoff_sec), '>');
          }
          $maxq->addExpression(
            "MAX(CAST(DATEDIFF(second, '1970-01-01', main2.[DATE_LAST_MOD]) AS BIGINT) * 1000000 + CAST(pub2.[SEQ_NO_115] AS BIGINT))",
            'max_hw'
          );
          $max_hw = $maxq->execute()->fetchField();
          if ($max_hw !== FALSE && $max_hw !== NULL) {
            \Drupal::state()->set($target_key, (int) $max_hw);
          }
        }
      }
      catch (\Exception $e) {
        \Drupal::logger('usda_aris_public_data')->error('Failed to compute run max highwater for Publications: @msg', ['@msg' => $e->getMessage()]);
      }

      $query->orderBy('main.DATE_LAST_MOD', 'ASC');
      $query->orderBy('pub.SEQ_NO_115', 'ASC');

      return $query;
    }

    /**
     * {@inheritdoc}
     */
    public function fields() {
        $fields = [
          'pub_pub_id' =>
            ['label' => $this->t('Publication ID'),
              'type' => 'integer'],
          'pub_project_id' =>
            ['label' => $this->t('Publication Project ID'),
              'type' => 'integer'],
          'pub_type' =>
            ['label' => $this->t('Publication Type'),
              'type' => 'string'],
          'pub_modecode' =>
            ['label' => $this->t('Publication MODECODE'),
              'type' => 'string'],
          'pub_loc_modecode' =>
            ['label' => $this->t('Publication Location MODECODE'),
              'type' => 'string',
            ],
          'pub_title' =>
            ['label' => $this->t('Publication Title'),
              'type' => 'string'],
          'pub_citation' =>
            ['label' => $this->t('Citation'),
              'type' => 'string'],
          'pub_doi' =>
            ['label' => $this->t('Digital Object Indicator'),
              'type' => 'string'],
          'pub_summary' =>
            ['label' => $this->t('Summary'),
              'type' => 'string'],
          'pub_abstract' =>
            ['label' => $this->t('Abstract'),
              'type' => 'string'],
          'pub_journal' =>
            ['label' => $this->t('Journal'),
              'type' => 'string'],
          'pub_journal_code' =>
            ['label' => $this->t('Journal Code'),
              'type' => 'string'],
          'pub_url' =>
            ['label' => $this->t('Reprint URL'),
              'type' => 'string'],
          'pub_approval_date' =>
            ['label' => $this->t('Approval Date'),
              'type' => 'date'],
          'pub_acceptance_date' =>
            ['label' => $this->t('Acceptance Date'),
              'type' => 'date'],
          'pub_publication_date' =>
            ['label' => $this->t('Publication Date'),
              'type' => 'date'],
          'pub_date_active' =>
            ['label' => $this->t('Date Active'),
              'type' => 'date'],
          'pub_date_created' =>
            ['label' => $this->t('Created Date'),
              'type' => 'date'],
          'pub_date_last_mod' =>
            ['label' => $this->t('Updated Date'),
              'type' => 'date'],
          'pub_authors' =>
            ['label' => $this->t('Publication Authors'),
              'type' => 'string',
              'multivalued' => TRUE],
          'pub_authors_ids' =>
            ['label' => $this->t('Publication Authors IDs'),
             'type' => 'integer',
             'multivalued' => TRUE],
          'pub_nat_programs' =>
            ['label' => $this->t('National Programs'),
             'type' => 'integer',
             'multivalued' => TRUE],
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
            'pub_pub_id' => [
                'type' => 'integer',
                'table_column' => 'pub.SEQ_NO_115',
            ],
        ];
    }

  /**
   * Retrieves values for multivalued fields - Authors for Pubs.
   *
   * @param int $pub_id
   * @param string $field
   *
   * @return array
   */
    public function getMultivaluedFieldValues(int $pub_id, string $field): array {
      if (!in_array($field, ['pub_authors', 'pub_authors_ids', 'pub_nat_programs'])) {
        return [];
      }
      if ($field == 'pub_nat_programs') {
        return $this->getNatPrograms($pub_id);
      }
      static $author_ids;
      if ($field == 'pub_authors_ids' && isset($author_ids[$pub_id])) {
        return $author_ids[$pub_id];
      }
      $author_ids[$pub_id] = [];
      $query = $this->select('v_AH115_Authors', 'a');
      $query->leftJoin('People', 'p', 'a.EMP_ID = p.EmpID');
      $query->leftJoin('REF_NONARS_AUTHORS', 'n', 'n.NONARS_SEQNO = a.NON_ARS_SEQNO');
      $query->addField('p', 'PersonID', 'person_id');
      $query->addField('a', 'FIRST_NAME', 'first_name');
      $query->addField('a', 'LAST_NAME', 'last_name');
      $query->addField('a', 'AUTHORSHIP', 'order');
      $query->addField('n', 'EMPLOYER_NAME', 'org');
      $query->condition('a.SEQ_NO_115', $pub_id);
      $query->orderBy('a.AUTHORSHIP', 'ASC');
      $raw_data = $query->execute()->fetchAll();
      if (!empty($raw_data)) {
        $authors = [];
        foreach ($raw_data as $row) {
          if ($field == 'pub_authors') {
            $author = $row['order'] . ':';
            $author .= $row['person_id'] ?: $row['last_name'] . ',' . $row['first_name'];
            if (!empty($row['org'])) {
              $author .= ' - ' . $row['org'];
            }
            $authors[] = $author;
          }
          if (!empty($row['person_id'])) {
            $author_ids[$pub_id][] = $row['person_id'];
          }
        }
        return $field == 'pub_authors' ? $authors : $author_ids[$pub_id];
      }
      return [];
    }

  /**
   * Gets National Programs for Pub ID.
   *
   * @param int $pub_id
   *   The Project ID.
   *
   * @return array
   *   The national programs.
   */
  private function getNatPrograms(int $pub_id): array {
    $query = $this->select('v_AH_Public_115S', 'pub');
    $query->leftJoin('A416_NATIONAL_PROGRAM', 'prjnp', 'prjnp.accn_no = pub.ACCN_NO');
    $query->addField('prjnp', 'NP_CODE', 'pub_np_code');
    $query->condition('pub.SEQ_NO_115', $pub_id);
    $raw_data = $query->execute()->fetchAll();
    $data = [];
    foreach ($raw_data as $row) {
      if (!empty($row['pub_np_code'])) {
        $data[] = $row['pub_np_code'];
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
        $datasource = $this->configuration['constants']['datasource'] ?? 'aris:aris_pubs';
        $pub_id = $row->getSourceProperty('pub_pub_id');
        // Ensure item_id prefix aligns with datasource to update existing rows.
        $publication_item_id = $datasource . '/pub_pub_id/' . $pub_id;
        $row->setSourceProperty('publication_item_id', $publication_item_id);
        // Updated timestamp (DATE_LAST_MOD is guaranteed NOT NULL by query()).
        $date_last_mod = (int) strtotime($row->getSourceProperty('pub_date_last_mod'));
        $row->setSourceProperty('changed', (int) $date_last_mod);

        // Synthetic high-water to avoid ties when many rows share exact
        // DATE_LAST_MOD. Compose from timestamp and the unique id.
        $highwater = ((int) $date_last_mod) * 1000000 + (int) $pub_id;
        $row->setSourceProperty('pub_highwater', $highwater);
      }
        return parent::prepareRow($row);
    }

}
