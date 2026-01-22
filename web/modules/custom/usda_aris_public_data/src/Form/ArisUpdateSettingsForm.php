<?php

namespace Drupal\usda_aris_public_data\Form;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Component\Utility\NestedArray;

/**
 * Settings form for ARIS update migrations cutoff behavior.
 */
class ArisUpdateSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['usda_aris_public_data.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'usda_aris_public_data_update_settings_form';
  }

  /**
   * Migration ids supported by this UI.
   */
  protected function getSupportedMigrations(): array {
    return [
      'aris_people' => 'People (initial) — aris_people',
      'aris_people_update' => 'People (update) — aris_people_update',
      'aris_pubs' => 'Publications (initial) — aris_pubs',
      'aris_pubs_update' => 'Publications (update) — aris_pubs_update',
      'aris_projects' => 'Projects (initial) — aris_projects',
      'aris_projects_update' => 'Projects (update) — aris_projects_update',
    ];
  }

  /**
   * Map migration id to index/datasource pair for max(changed).
   */
  protected function getIndexDatasourceForMigration(string $migration_id): array {
    $map = [
      'aris_people' => ['aris_public_data', 'aris:aris_people'],
      'aris_people_update' => ['aris_public_data', 'aris:aris_people'],
      'aris_pubs' => ['aris_public_data', 'aris:aris_pubs'],
      'aris_pubs_update' => ['aris_public_data', 'aris:aris_pubs'],
      'aris_projects' => ['aris_public_data', 'aris:aris_projects'],
      'aris_projects_update' => ['aris_public_data', 'aris:aris_projects'],
    ];
    return $map[$migration_id] ?? [NULL, NULL];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('usda_aris_public_data.settings');

    $migrations = $this->getSupportedMigrations();
    $selected = $form_state->getValue('migration_id');
    if (empty($selected) || !isset($migrations[$selected])) {
      // Remember last selected migration per-user.
      try {
        $tempstore = \Drupal::service('user.private_tempstore')->get('usda_aris_public_data');
        $remembered = $tempstore->get('last_selected_migration');
      }
      catch (\Exception $e) {
        $remembered = NULL;
      }
      $selected = $remembered && isset($migrations[$remembered]) ? $remembered : 'aris_people_update';
    }

    $use_map = $config->get('use_last_imported_cutoff') ?? [];
    $use_flag = !empty($use_map[$selected]);

    // Read current values for display.
    [$index_id, $datasource] = $this->getIndexDatasourceForMigration($selected);
    $max_changed = NULL;
    if ($index_id && $datasource) {
      try {
        $connection = \Drupal::database();
        $q = $connection->select('search_api_item', 's')
          ->condition('s.index_id', $index_id)
          ->condition('s.datasource', $datasource);
        $q->addExpression('MAX(changed)', 'max_changed');
        $val = $q->execute()->fetchField();
        if ($val !== FALSE && $val !== NULL) {
          $max_changed = (int) $val;
        }
      }
      catch (\Exception $e) {
        // Ignore.
      }
    }
    $last_imported_ms = NULL;
    try {
      $store = \Drupal::keyValue('migrate_last_imported');
      $li = $store->get($selected);
      if ($li) {
        $last_imported_ms = (int) $li;
      }
    }
    catch (\Exception $e) {}

    $form['migration_id'] = [
      '#type' => 'select',
      '#title' => $this->t('Migration'),
      '#options' => $migrations,
      '#default_value' => $selected,
      '#required' => TRUE,
      '#description' => $this->t('Select a migration to view and adjust its cutoff controls.'),
      '#ajax' => [
        'callback' => '::ajaxUpdateCurrent',
        'event' => 'change',
        'wrapper' => 'aris-update-current',
      ],
    ];

    $form['use_last_imported'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use migrate last-imported in cutoff (min of max(changed) and last-imported)'),
      '#default_value' => $use_flag,
      '#description' => $this->t('When checked, the cutoff for the update query will be the minimum of max(changed) and the migrate last-imported time.'),
    ];

    // AJAX wrapper for current values. Only this portion is updated on change.
    $form['current_wrapper'] = [
      '#type' => 'container',
      '#attributes' => [
        'id' => 'aris-update-current',
      ],
    ];

    $form['current_wrapper']['current'] = [
      '#type' => 'details',
      '#title' => $this->t('Current values'),
      '#open' => TRUE,
    ];
    $form['current_wrapper']['current']['current_index'] = [
      '#markup' => '<div><strong>' . $this->t('Index/Datasource') . ':</strong> ' . ($index_id ?: '-') . ' / ' . ($datasource ?: '-') . '</div>',
    ];
    $form['current_wrapper']['current']['current_max_changed'] = [
      '#markup' => '<div><strong>' . $this->t('MAX(changed)') . ':</strong> ' . ($max_changed !== NULL ? ($max_changed . ' (' . gmdate('Y-m-d H:i:s', $max_changed) . ' UTC)') : $this->t('n/a')) . '</div>',
    ];
    $form['current_wrapper']['current']['current_last_imported'] = [
      '#markup' => '<div><strong>' . $this->t('Last imported (migrate_tools)') . ':</strong> ' . ($last_imported_ms !== NULL ? ($last_imported_ms . ' ms (' . gmdate('Y-m-d H:i:s', (int) floor($last_imported_ms / 1000)) . ' UTC)') : $this->t('n/a')) . '</div>',
    ];

    $form['last_imported'] = [
      '#type' => 'datetime',
      '#title' => $this->t('Set Last Imported (UTC)'),
      '#description' => $this->t('Pick a date/time in UTC to store as migrate last-imported for the selected migration.'),
      '#default_value' => NULL,
      '#required' => FALSE,
      '#date_timezone' => 'UTC',
      // If the user selects only a date, default time to 00:00:00.
      '#element_validate' => ['::validateLastImportedDefaultTime'],
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save setting'),
      '#button_type' => 'primary',
    ];
    $form['actions']['set_last_imported'] = [
      '#type' => 'submit',
      '#value' => $this->t('Update Last Imported'),
      '#submit' => ['::submitSetLastImported'],
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * AJAX callback to refresh the current values section when migration changes.
   */
  public function ajaxUpdateCurrent(array &$form, FormStateInterface $form_state) {
    // Persist selection so a page reload shows the same migration by default.
    $migration_id = $form_state->getValue('migration_id');
    if (!empty($migration_id)) {
      try {
        \Drupal::service('user.private_tempstore')->get('usda_aris_public_data')->set('last_selected_migration', $migration_id);
      }
      catch (\Exception $e) {}
    }
    return $form['current_wrapper'];
  }

  /**
   * Element validator: Default time to 00:00:00 when only date is provided.
   */
  public function validateLastImportedDefaultTime(array &$element, FormStateInterface $form_state, array &$form): void {
    $input = $form_state->getUserInput();
    $parents = $element['#parents'];
    $value = NestedArray::getValue($input, $parents);
    if (is_array($value)) {
      $date = $value['date'] ?? '';
      $time = $value['time'] ?? '';
      if (!empty($date) && (empty($time) || trim($time) === '')) {
        // Set default time to midnight UTC.
        $value['time'] = '00:00:00';
        NestedArray::setValue($input, $parents, $value);
        $form_state->setUserInput($input);
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    parent::submitForm($form, $form_state);

    $migration_id = $form_state->getValue('migration_id');
    $flag = (bool) $form_state->getValue('use_last_imported');

    $config = $this->configFactory()->getEditable('usda_aris_public_data.settings');
    $map = $config->get('use_last_imported_cutoff') ?? [];
    $map[$migration_id] = $flag;
    $config->set('use_last_imported_cutoff', $map)->save();

    // Remember selection for future loads and rebuild to reflect changes.
    try {
      \Drupal::service('user.private_tempstore')->get('usda_aris_public_data')->set('last_selected_migration', $migration_id);
    }
    catch (\Exception $e) {}
    $form_state->setRebuild(TRUE);

    $this->messenger()->addStatus($this->t('Setting saved for @id.', ['@id' => $migration_id]));
  }

  /**
   * Submit handler to set migrate_last_imported.
   */
  public function submitSetLastImported(array &$form, FormStateInterface $form_state) {
    $migration_id = $form_state->getValue('migration_id');
    /** @var \Drupal\Core\Datetime\DrupalDateTime|null $dt */
    $dt = $form_state->getValue('last_imported');
    if (!$dt instanceof DrupalDateTime) {
      $this->messenger()->addError($this->t('Please select a valid date/time.'));
      return;
    }
    $timestamp = (int) $dt->getTimestamp();
    $ms = $timestamp * 1000;
    try {
      \Drupal::keyValue('migrate_last_imported')->set($migration_id, $ms);
      // Remember selection and rebuild form to show updated current values.
      try {
        \Drupal::service('user.private_tempstore')->get('usda_aris_public_data')->set('last_selected_migration', $migration_id);
      }
      catch (\Exception $e) {}
      $form_state->setRebuild(TRUE);
      $this->messenger()->addStatus($this->t('Last imported set for @id: @ts (@date UTC).', [
        '@id' => $migration_id,
        '@ts' => $ms,
        '@date' => gmdate('Y-m-d H:i:s', $timestamp),
      ]));
    }
    catch (\Exception $e) {
      $this->messenger()->addError($this->t('Failed to set last imported: @msg', ['@msg' => $e->getMessage()]));
    }
  }
}
