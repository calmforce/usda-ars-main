#!/usr/bin/env bash

# This file is designed to perform incremental migrations as a scheduled cron job.

set -e

export app_root=${2}

function main() {
  migrate_help "$@"
  migrate_select "$@"
  migrate_install "$@"
  migrate_import "$@"
  migrate_uninstall "$@"
}

function migrate_help() {
  if [[ $1 == '--help' ]] || [[ $1 == 'help' ]]; then
    echo "1. Enter command: \"$0 install /var/www/html/ars.usda/gov\" to install the incremental migration cron job in '/etc/cron.d/migrate_incrementals and set the application root path to /var/www/html/ars.usda/gov'."
    echo "2. Enter command: \"$0 import /var/www/html/ars.usda.gov\" to execute the import migration cron job with an application root path of /var/www/html."
    echo "3. Enter command: \"$0 uninstall\" to remove the cron job."
  fi
}

function migrate_select() {
  if [[ -z $1 ]]; then
    echo "Enter 1 to install the incremental migration cron job in '/etc/cron.d/migrate_incrementals'"
    echo "Enter 2 to execute the incremental migration imports:"
    echo "Enter 3 to uninstall the incremental migration cron job."

    read -erp "Enter selection 1, 2, or 3: " select

    if [[ $select == '1' ]] || [[ $select == '2' ]]; then
      echo "Enter web application path or press enter to use the default path: /var/www/html/ars.usda.gov."
      read -erp "Enter path: " app_root
      if [[ -z $app_root ]]; then
        app_root='/var/www/html/ars.usda.gov'
        echo "Using default value: $app_root"
      fi      
    fi
  fi  
}

function migrate_install() {
  if [[ $select == '1' ]] || [[ $1 == 'install' ]]; then
    migrate_check_app_path
    
    echo "Installing daily migrate cron job to /etc/cron.d/migrate_incremental:"
    local cron_job="0 19 * * * root bash $app_root/scripts/migrate_incrementals.sh import $app_root";
    sudo printf "%s\n" "$cron_job" | sudo tee /etc/cron.d/migrate_incrementals
    echo "Cron job created."
  fi
}

function migrate_import() {
  if [[ $select == '2' ]] || [[ $1 == 'import' ]]; then
    migrate_check_app_path
    
    echo "Importing people:"
    # shellcheck disable=all
    "$app_root/vendor/bin/drush" php:eval \
    '$app_root = getenv("app_root");
    $import = shell_exec("$app_root/vendor/bin/drush migrate:import aris_people_update 2>&1");
    $log = sprintf("Incremental migration of People: %s", $import);
    print $log;
    \Drupal::logger("usda_ars_migrate")->info($log);' || true

    echo "Importing projects:"
    # shellcheck disable=all
    "$app_root/vendor/bin/drush" php:eval \
    '$app_root = getenv("app_root");
    $import = shell_exec("$app_root/vendor/bin/drush migrate:import aris_projects_update 2>&1");
    $log = sprintf("Incremental migration of Projects: %s", $import);
    print $log;
    \Drupal::logger("usda_ars_migrate")->info($log);' || true

    echo "Importing publications:"
    # shellcheck disable=all
    "$app_root/vendor/bin/drush" php:eval \
    '$app_root = getenv("app_root");
    $import = shell_exec("$app_root/vendor/bin/drush migrate:import aris_pubs_update 2>&1");
    $log = sprintf("Incremental migration of Publications: %s", $import);
    print $log;
    \Drupal::logger("usda_ars_migrate")->info($log);' || true

    echo "Drupal Recent Logs (Watchdog) have been created."
  fi
}

function migrate_uninstall() {
  if [[ $select == '3' ]] || [[ $1 == 'uninstall' ]]; then
    echo "Uninstalling migrate_increments cron job:"
    sudo rm -v /etc/cron.d/migrate_incrementals
  fi
}

function migrate_check_app_path() {
  if [[ ! -d $app_root/vendor/bin ]]; then
    echo "The application root path \"$app_root\" is not valid or does not exist."
    echo "Enter a valid application path. For example: /var/www/html/ars.usda.gov."
    exit 1;
  fi  
}

main "$@"
