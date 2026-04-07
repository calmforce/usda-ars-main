#!/usr/bin/env bash

# This file is designed to perform incremental migrations as a scheduled cron job.

set -e

export app_root=${2}

function main() {
  migrate_help "$@"
  migrate_install "$@"
  migrate_import "$@"
  migrate_uninstall "$@"
}

function migrate_help() {
  if [[ -z $1 ]] || [[ $1 == '--help' ]] || [[ $1 == 'help' ]]; then
    echo "1. Enter command: \"$0 install /var/www/html\" to install the incremental migration cron job in '/etc/cron.d/migrate_incrementals and set the application root path to /var/www/html'."
    echo "2. Enter command: \"$0 import /var/www/html\" to execute the import migration cron job with an application root path of /var/www/html."
    echo "3. Enter command: \"$0 uninstall\" to remove the cron job."
  fi
}

function migrate_install() {
  migrate_check_app_path
  
  if [[ $1 == 'install' ]] && [[ -d $app_root ]]; then
    echo "Installing daily migrate cron job to /etc/cron.d/migrate_incremental:"
    local cron_job="0 19 * * * root bash $app_root/ars.usda.gov/scripts/migrate_incrementals.sh import $app_root";
    sudo printf "%s\n" "$cron_job" | sudo tee /etc/cron.d/migrate_incrementals
  fi
}

function migrate_import() {
  migrate_check_app_path
  
  if [[ $1 == 'import' ]] && [[ -d $app_root ]]; then
    echo "Importing people:"
    # shellcheck disable=all
    "$app_root/ars.usda.gov/vendor/bin/drush" php:eval \
    '$app_root = getenv("app_root");
    $import = shell_exec("$app_root/ars.usda.gov/vendor/bin/drush migrate:import aris_people_update 2>&1");
    $log = sprintf("Incremental migration of People: %s", $import);
    print $log;
    \Drupal::logger("usda_ars_migrate")->info($log);' || true

    echo "Importing projects:"
    # shellcheck disable=all
    "$app_root/ars.usda.gov/vendor/bin/drush" php:eval \
    '$app_root = getenv("app_root");
    $import = shell_exec("$app_root/ars.usda.gov/vendor/bin/drush migrate:import aris_projects_update 2>&1");
    $log = sprintf("Incremental migration of Projects: %s", $import);
    print $log;
    \Drupal::logger("usda_ars_migrate")->info($log);' || true

    echo "Importing publications:"
    # shellcheck disable=all
    "$app_root/ars.usda.gov/vendor/bin/drush" php:eval \
    '$app_root = getenv("app_root");
    $import = shell_exec("$app_root/ars.usda.gov/vendor/bin/drush migrate:import aris_pubs_update 2>&1");
    $log = sprintf("Incremental migration of Publications: %s", $import);
    print $log;
    \Drupal::logger("usda_ars_migrate")->info($log);' || true

    echo "Drupal Watchdog (Recent Logs) have been created."
  fi
}

function migrate_uninstall() {
  if [[ $1 == 'uninstall' ]]; then
    echo "Uninstalling migrate_increments cron job:"
    sudo rm -v /etc/cron.d/migrate_incrementals
  fi
}

function migrate_check_app_path() {
  if [[ ! -d $app_root ]]; then
    echo "The application document root path $app_root does not exist."
    echo "Enter a valid application path as the second argument and try again. For example: /var/www/html"
    exit 1;
  fi  
}

main "$@"
