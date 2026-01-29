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
   * Returns the initial migration id for a given update migration.
   *
   * If a non-update migration id is provided, returns NULL.
   */
  protected function getInitialMigrationIdForUpdate(string $migration_id): ?string {
    $map = [
      'aris_people_update' => 'aris_people',
      'aris_pubs_update' => 'aris_pubs',
      'aris_projects_update' => 'aris_projects',
    ];
    return $map[$migration_id] ?? NULL;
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
        $tempstore = \Drupal::service('tempstore.private')->get('usda_aris_public_data');
        $remembered = $tempstore->get('last_selected_migration');
      }
      catch (\Exception $e) {
        \Drupal::logger('usda_aris_public_data')->error('Failed to read private tempstore (build): @msg', ['@msg' => $e->getMessage()]);
        $remembered = NULL;
      }
      $selected = $remembered && isset($migrations[$remembered]) ? $remembered : 'aris_people_update';
    }

    $use_map = $config->get('use_last_imported_cutoff') ?? [];
    $saved_flag = !empty($use_map[$selected]);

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
        \Drupal::logger('usda_aris_public_data')->error('Failed to fetch MAX(changed): @msg', ['@msg' => $e->getMessage()]);
      }
    }
    $last_imported_ms = NULL;
    try {
      $store = \Drupal::keyValue('migrate_last_imported');
      $last_imported_value = $store->get($selected);
      if ($last_imported_value !== NULL && $last_imported_value !== FALSE) {
        $last_imported_ms = (int) $last_imported_value;
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('usda_aris_public_data')->error('Failed to read migrate_last_imported for @id: @msg', ['@id' => $selected, '@msg' => $e->getMessage()]);
    }

    // Consider fallback to initial migration's Last Imported for update migrations
    // to determine if the checkbox should be ENABLED (not its saved value).
    $has_any_last_imported = ($last_imported_ms !== NULL);
    if (!$has_any_last_imported) {
      $initial_for_update = $this->getInitialMigrationIdForUpdate($selected);
      if ($initial_for_update) {
        try {
          $initial_last_imported_value = \Drupal::keyValue('migrate_last_imported')->get($initial_for_update);
          $has_any_last_imported = ($initial_last_imported_value !== NULL && $initial_last_imported_value !== FALSE);
        }
        catch (\Exception $e) {
          \Drupal::logger('usda_aris_public_data')->error('Failed to read migrate_last_imported for initial @id: @msg', ['@id' => $initial_for_update, '@msg' => $e->getMessage()]);
        }
      }
    }
    // Saved flag is the stored preference; effective applies only if LI exists.
    $effective_use_flag = $has_any_last_imported ? $saved_flag : FALSE;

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
        'wrapper' => 'aris-update-state',
      ],
    ];
    // AJAX wrapper for state (checkbox + current values). Only this portion is updated on change.
    $form['state_wrapper'] = [
      '#type' => 'container',
      '#attributes' => [
        'id' => 'aris-update-state',
      ],
    ];

    // Place per-migration checkbox inside the AJAX wrapper so it refreshes per selection.
    $form['state_wrapper']['use_last_imported'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use migrate last-imported in cutoff (min of max(changed) and last-imported)'),
      // Show the SAVED value, independent of availability; disable when not applicable.
      '#default_value' => $saved_flag ? 1 : 0,
      '#description' => $this->t('When checked, the cutoff for the update query will be the minimum of max(changed) and the migrate last-imported time.'),
      '#disabled' => !$has_any_last_imported,
    ];

    // Inline summary (no messenger in AJAX): show saved vs effective clearly.
    $saved_label_inline = $saved_flag ? $this->t('YES') : $this->t('NO');
    $effective_label_inline = $effective_use_flag ? $this->t('YES') : $this->t('NO');
    $form['state_wrapper']['summary'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['uarsa-summary']],
      'text' => [
        '#markup' => '<div><strong>' . $this->t('Use Last Imported') . ':</strong> ' . $this->t('Saved=@saved; Effective=@effective', [
          '@saved' => $saved_label_inline,
          '@effective' => $effective_label_inline,
        ]) . '</div>',
      ],
    ];

    $form['state_wrapper']['current'] = [
      '#type' => 'details',
      '#title' => $this->t('Current values'),
      '#open' => TRUE,
    ];
    $form['state_wrapper']['current']['current_index'] = [
      '#markup' => '<div><strong>' . $this->t('Index/Datasource') . ':</strong> ' . ($index_id ?: '-') . ' / ' . ($datasource ?: '-') . '</div>',
    ];
    $form['state_wrapper']['current']['current_max_changed'] = [
      '#markup' => '<div><strong>' . $this->t('MAX(changed)') . ':</strong> ' . ($max_changed !== NULL ? ($max_changed . ' (' . gmdate('Y-m-d H:i:s', $max_changed) . ' UTC)') : $this->t('n/a')) . '</div>',
    ];
    $form['state_wrapper']['current']['current_last_imported'] = [
      '#markup' => '<div><strong>' . $this->t('Last imported (migrate_tools)') . ':</strong> ' . ($last_imported_ms !== NULL ? ($last_imported_ms . ' ms (' . gmdate('Y-m-d H:i:s', (int) floor($last_imported_ms / 1000)) . ' UTC)') : $this->t('n/a')) . '</div>',
    ];

    // Initialize the Last Imported picker with current value when available.
    $default_dt = NULL;
    if ($last_imported_ms !== NULL) {
      try {
        $default_dt = new DrupalDateTime(gmdate('Y-m-d H:i:s', (int) floor($last_imported_ms / 1000)), 'UTC');
      }
      catch (\Exception $e) {
        \Drupal::logger('usda_aris_public_data')->error('Failed to build default datetime for Last Imported: @msg', ['@msg' => $e->getMessage()]);
      }
    }

    $form['state_wrapper']['last_imported'] = [
      '#type' => 'datetime',
      '#title' => $this->t('Set Last Imported (UTC)'),
      '#description' => $this->t('Pick a date/time in UTC to store as migrate last-imported for the selected migration.'),
      '#default_value' => $default_dt,
      '#required' => FALSE,
      '#date_timezone' => 'UTC',
      // Use 12-hour format with AM/PM to match the widget behavior.
      '#date_time_format' => 'h:i:s A',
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
        \Drupal::service('tempstore.private')->get('usda_aris_public_data')->set('last_selected_migration', $migration_id);
      }
      catch (\Exception $e) {
        \Drupal::logger('usda_aris_public_data')->error('Failed to write private tempstore (AJAX): @msg', ['@msg' => $e->getMessage()]);
      }
    }
    // Clear any stale user input so defaults apply for the new selection.
    $input = $form_state->getUserInput();
    if (isset($input['state_wrapper']['use_last_imported'])) {
      unset($input['state_wrapper']['use_last_imported']);
    }
    if (isset($input['state_wrapper']['last_imported'])) {
      unset($input['state_wrapper']['last_imported']);
    }
    $form_state->setUserInput($input);
    $form_state->unsetValue(['state_wrapper', 'use_last_imported']);
    $form_state->unsetValue(['state_wrapper', 'last_imported']);

    // Ensure the checkbox and datetime show the freshly computed defaults for
    // the newly selected migration. This affects only the AJAX-refresh and
    // does not lock the values for a subsequent Save submit.
    try {
      $selected = $form_state->getValue('migration_id');
      $config = \Drupal::config('usda_aris_public_data.settings');
      $map = $config->get('use_last_imported_cutoff') ?? [];
      $saved_flag_now = !empty($map[$selected]);
      $form['state_wrapper']['use_last_imported']['#default_value'] = $saved_flag_now ? 1 : 0;
      $form['state_wrapper']['use_last_imported']['#value'] = $saved_flag_now ? 1 : 0;

      // Reset the datetime default to the selected migration's LI.
      $dt_default = NULL;
      try {
        $li = \Drupal::keyValue('migrate_last_imported')->get($selected);
        if ($li) {
          $dt_default = new DrupalDateTime(gmdate('Y-m-d H:i:s', (int) floor(((int) $li) / 1000)), 'UTC');
        }
      }
      catch (\Exception $e) {}
      $form['state_wrapper']['last_imported']['#default_value'] = $dt_default;
    }
    catch (\Exception $e) {}

    // Debug log (temporary): capture selected, saved, availability, effective.
    try {
      $config = \Drupal::config('usda_aris_public_data.settings');
      $map = $config->get('use_last_imported_cutoff') ?? [];
      $saved_flag_dbg = !empty($map[$migration_id]);
      $has_any_last_imported_dbg = FALSE;
      try {
        $val = \Drupal::keyValue('migrate_last_imported')->get($migration_id);
        $has_any_last_imported_dbg = !($val === NULL || $val === FALSE);
      }
      catch (\Exception $e) {}
      if (!$has_any_last_imported_dbg) {
        $initial_for_update = $this->getInitialMigrationIdForUpdate($migration_id);
        if ($initial_for_update) {
          try {
            $ival = \Drupal::keyValue('migrate_last_imported')->get($initial_for_update);
            $has_any_last_imported_dbg = !($ival === NULL || $ival === FALSE);
          }
          catch (\Exception $e) {}
        }
      }
      $effective_flag_dbg = $has_any_last_imported_dbg ? $saved_flag_dbg : FALSE;
      \Drupal::logger('usda_aris_public_data')->notice('AJAX migration switch: id=@id saved=@saved has_li=@hasli effective=@eff', [
        '@id' => $migration_id,
        '@saved' => $saved_flag_dbg ? 'YES' : 'NO',
        '@hasli' => $has_any_last_imported_dbg ? 'YES' : 'NO',
        '@eff' => $effective_flag_dbg ? 'YES' : 'NO',
      ]);
    }
    catch (\Exception $e) {}
    return $form['state_wrapper'];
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
        // Set default time to midnight in 12-hour format expected by widget.
        $value['time'] = '12:00:00 AM';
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
    $flag = (bool) $form_state->getValue(['state_wrapper', 'use_last_imported']);
    // Do not allow enabling when there is no last_imported timestamp
    // for either the selected migration or its initial (fallback).
    try {
      $last_imported_value = \Drupal::keyValue('migrate_last_imported')->get($migration_id);
      $has_last_imported_here = !($last_imported_value === NULL || $last_imported_value === FALSE);
      $has_any_last_imported = $has_last_imported_here;
      if (!$has_any_last_imported) {
        $initial_for_update = $this->getInitialMigrationIdForUpdate($migration_id);
        if ($initial_for_update) {
          $initial_last_imported_value = \Drupal::keyValue('migrate_last_imported')->get($initial_for_update);
          $has_any_last_imported = !($initial_last_imported_value === NULL || $initial_last_imported_value === FALSE);
        }
      }
      if (!$has_any_last_imported) {
        if ($flag) {
          $this->messenger()->addWarning($this->t('Cannot enable "Use migrate last-imported in cutoff" for @id because Last Imported is not set.', ['@id' => $migration_id]));
        }
        $flag = FALSE;
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('usda_aris_public_data')->error('Failed to read migrate_last_imported during save for @id: @msg', ['@id' => $migration_id, '@msg' => $e->getMessage()]);
    }

    $config = $this->configFactory()->getEditable('usda_aris_public_data.settings');
    $map = $config->get('use_last_imported_cutoff') ?? [];
    $map[$migration_id] = $flag;
    $config->set('use_last_imported_cutoff', $map)->save();

    // Remember selection for future loads and rebuild to reflect changes.
    try {
      \Drupal::service('tempstore.private')->get('usda_aris_public_data')->set('last_selected_migration', $migration_id);
    }
    catch (\Exception $e) {
      \Drupal::logger('usda_aris_public_data')->error('Failed to write private tempstore (submit): @msg', ['@msg' => $e->getMessage()]);
    }
    $form_state->setRebuild(TRUE);

    $this->messenger()->addStatus($this->t('Setting saved for @id.', ['@id' => $migration_id]));
  }

  /**
   * Submit handler to set migrate_last_imported.
   */
  public function submitSetLastImported(array &$form, FormStateInterface $form_state) {
    $migration_id = $form_state->getValue('migration_id');
    /** @var mixed $date_time */
    $date_time = $form_state->getValue(['state_wrapper', 'last_imported']);
    // Handle cases where the datetime element returns an array with 'object'.
    if (is_array($date_time) && isset($date_time['object']) && $date_time['object'] instanceof DrupalDateTime) {
      $date_time = $date_time['object'];
    }
    if (!$date_time instanceof DrupalDateTime) {
      // Attempt to construct from raw input with default midnight if time missing.
      $input = $form_state->getUserInput();
      $raw = $input['last_imported'] ?? NULL;
      if (is_array($raw) && !empty($raw['date'])) {
        $date = $raw['date'];
        $time = isset($raw['time']) && trim((string) $raw['time']) !== '' ? $raw['time'] : '12:00:00 AM';
        try {
          $date_time = new DrupalDateTime($date . ' ' . $time, 'UTC');
        }
        catch (\Exception $e) {
          \Drupal\Core\Logger\LoggerChannelFactoryInterface::class; // no-op to avoid unused import
          \Drupal::logger('usda_aris_public_data')->error('Failed to construct DrupalDateTime from input: @msg', ['@msg' => $e->getMessage()]);
          $date_time = NULL;
        }
      }
      if (!$date_time instanceof DrupalDateTime) {
        $this->messenger()->addError($this->t('Please select a valid date/time.'));
        return;
      }
    }
    $timestamp = (int) $date_time->getTimestamp();
    $ms = $timestamp * 1000;
    try {
      \Drupal::keyValue('migrate_last_imported')->set($migration_id, $ms);
      // Remember selection and rebuild form to show updated current values.
      try {
        \Drupal::service('tempstore.private')->get('usda_aris_public_data')->set('last_selected_migration', $migration_id);
      }
      catch (\Exception $e) {
        \Drupal::logger('usda_aris_public_data')->error('Failed to write private tempstore (set last imported): @msg', ['@msg' => $e->getMessage()]);
      }
      $form_state->setRebuild(TRUE);
      $this->messenger()->addStatus($this->t('Last imported set for @id: @ts (@date UTC).', [
        '@id' => $migration_id,
        '@ts' => $ms,
        '@date' => gmdate('Y-m-d H:i:s', $timestamp),
      ]));
    }
    catch (\Exception $e) {
      \Drupal::logger('usda_aris_public_data')->error('Failed to set migrate_last_imported for @id: @msg', ['@id' => $migration_id, '@msg' => $e->getMessage()]);
      $this->messenger()->addError($this->t('Failed to set last imported: @msg', ['@msg' => $e->getMessage()]));
    }
  }
}
