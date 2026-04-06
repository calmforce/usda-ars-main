#!/usr/bin/env bash

# This file is designed to perform incremental migrations as a scheduled cron job.

set -e

function main() {
  migrate_help "$@"
  migrate_install "$@"
  migrate_import "$@"
  migrate_uninstall "$@"
}

function migrate_help() {
  if [[ ! -n $1 ]] || [[ $1 == '--help' ]] || [[ $1 == 'help' ]]; then
    echo "Enter command '$0 install' to install the incremental migration cron job in '/etc/cron.d/migrate_incrementals'." 
    echo "Enter command '$0 import' to execute the migration cron job."
    echo "Enter command '$0 uninstall' to remove the cron job."
  fi
}

function migrate_install() {
  if [[ $1 == 'install' ]]; then
    echo "Installing daily migrate cron job to /etc/cron.d/migrate_incremental:"
    local cron_job="0 19 * * * root bash /var/www/html/ars.usda.gov/scripts/migrate_incrementals.sh import";
    sudo printf "%s\n" "$cron_job" | sudo tee /etc/cron.d/migrate_incrementals
  fi
}

function migrate_import() {
  if [[ $1 == 'import' ]]; then
    echo "Importing people:"
    # shellcheck disable=all
    /var/www/html/ars.usda.gov/vendor/bin/drush php:eval \
    '$import = shell_exec("/var/www/html/ars.usda.gov/vendor/bin/drush migrate:import aris_people_update 2>&1");
    $log = sprintf("Incremental migration of People: %s", $import);
    \Drupal::logger("usda_ars_migrate")->info($log);' || true

    echo "Importing projects:"
    /var/www/html/ars.usda.gov/vendor/bin/drush php:eval \
    '$import = shell_exec("/var/www/html/ars.usda.gov/vendor/bin/drush migrate:import aris_projects_update 2>&1");
    $log = sprintf("Incremental migration of Projects: %s", $import);
    \Drupal::logger("usda_ars_migrate")->info($log);' || true

    echo "Importing publications:"
    /var/www/html/ars.usda.gov/vendor/bin/drush php:eval \
    '$import = shell_exec("/var/www/html/ars.usda.gov/vendor/bin/drush migrate:import aris_pubs_update 2>&1");
    $log = sprintf("Incremental migration of Publications: %s", $import);
    \Drupal::logger("usda_ars_migrate")->info($log);' || true
  fi
}

function migrate_uninstall() {
  if [[ $1 == 'uninstall' ]]; then
    echo "Uninstalling migrate_increments cron job:"
    sudo rm -v /etc/cron.d/migrate_incrementals
  fi
}

main "$@"
