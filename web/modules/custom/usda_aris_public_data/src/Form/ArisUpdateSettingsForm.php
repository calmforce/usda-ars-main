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

  // No extra helpers are needed for the simplified form.

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('usda_aris_public_data.settings');
    $migrations = $this->getSupportedMigrations();

    $selected = $form_state->get('selected_migration');

    // Step 1: Select migration (no AJAX).
    if (empty($selected) || !isset($migrations[$selected])) {
      $form['step'] = ['#markup' => '<h3>' . $this->t('Step 1: Select migration') . '</h3>'];
      $form['migration_id'] = [
        '#type' => 'select',
        '#title' => $this->t('Migration'),
        '#options' => $migrations,
        '#required' => TRUE,
      ];
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['next'] = [
        '#type' => 'submit',
        '#value' => $this->t('Next'),
        '#submit' => ['::submitSelectMigration'],
      ];
      return $form;
    }

    // Step 2: Edit setting for the selected migration.
    $form['step'] = ['#markup' => '<h3>' . $this->t('Step 2: Edit setting') . '</h3>'];
    $form['selected_info'] = [
      '#type' => 'item',
      '#title' => $this->t('Selected migration'),
      '#markup' => $selected,
    ];

    $use_map = $config->get('use_last_imported_cutoff') ?? [];
    $saved_flag = !empty($use_map[$selected]);
    $form['use_last_imported'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use migrate last-imported in cutoff'),
      '#default_value' => $saved_flag ? 1 : 0,
    ];

    // Last Imported control; prefill from keyValue if available.
    $default_dt = NULL;
    try {
      $li = \Drupal::keyValue('migrate_last_imported')->get($selected);
      if ($li) {
        $default_dt = new DrupalDateTime(gmdate('Y-m-d H:i:s', (int) floor(((int) $li) / 1000)), 'UTC');
      }
    }
    catch (\Exception $e) {}
    $form['last_imported'] = [
      '#type' => 'datetime',
      '#title' => $this->t('Last Imported (UTC)'),
      '#default_value' => $default_dt,
      '#required' => FALSE,
      '#date_timezone' => 'UTC',
      '#date_time_format' => 'h:i:s A',
      '#element_validate' => ['::validateLastImportedDefaultTime'],
      '#description' => $this->t('Pick date/time and click Save to update the stored Last Imported.'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['back'] = [
      '#type' => 'submit',
      '#value' => $this->t('Back'),
      '#submit' => ['::submitBack'],
    ];
    $form['actions']['save'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
      '#button_type' => 'primary',
      '#submit' => ['::submitSaveAll'],
    ];

    return $form;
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
    // Unused in 2-step flow.
    $form_state->setRebuild(TRUE);
  }

  /**
   * Step 1 submit: select migration.
   */
  public function submitSelectMigration(array &$form, FormStateInterface $form_state) : void {
    $selected = $form_state->getValue('migration_id');
    $form_state->set('selected_migration', $selected);
    $form_state->setRebuild(TRUE);
  }

  /**
   * Step 2 submit: back to selection.
   */
  public function submitBack(array &$form, FormStateInterface $form_state) : void {
    $form_state->set('selected_migration', NULL);
    $form_state->setRebuild(TRUE);
  }

  /**
   * Step 2 submit: save both flag and Last Imported.
   */
  public function submitSaveAll(array &$form, FormStateInterface $form_state) : void {
    $migration_id = $form_state->get('selected_migration');
    if (empty($migration_id)) {
      $this->messenger()->addError($this->t('No migration selected.'));
      return;
    }
    // Save flag to config.
    $flag = (bool) $form_state->getValue('use_last_imported');
    $config = $this->configFactory()->getEditable('usda_aris_public_data.settings');
    $map = $config->get('use_last_imported_cutoff') ?? [];
    $map[$migration_id] = $flag;
    $config->set('use_last_imported_cutoff', $map)->save();

    // Save Last Imported if provided.
    $date_time = $form_state->getValue('last_imported');
    if (is_array($date_time) && isset($date_time['object']) && $date_time['object'] instanceof DrupalDateTime) {
      $date_time = $date_time['object'];
    }
    if ($date_time instanceof DrupalDateTime) {
      $timestamp = (int) $date_time->getTimestamp();
      $ms = $timestamp * 1000;
      try {
        \Drupal::keyValue('migrate_last_imported')->set($migration_id, $ms);
      }
      catch (\Exception $e) {
        $this->messenger()->addError($this->t('Failed to set Last Imported: @msg', ['@msg' => $e->getMessage()])) ;
      }
    }

    $this->messenger()->addStatus($this->t('Saved settings for @id.', ['@id' => $migration_id]));
    $form_state->setRebuild(TRUE);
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
