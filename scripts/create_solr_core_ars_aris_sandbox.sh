#!/usr/bin/env bash

set -e

function main() {
  check_dependencies
  create_ars_aris_sandbox
}

function check_dependencies() {
  echo "Checking dependencies"
  if [[ -f $HOME/install_solr.sh ]]; then
    script_path="$HOME"
  elif [[ -f /app/ars.usda.gov/scripts/install_solr.sh ]]; then
    script_path='/app/ars.usda.gov/scripts'
  else
    echo "The install_solr.sh script was not found. Please place it in the $HOME directory and try again."
    exit 1
  fi
}

function create_ars_aris_sandbox() {
  echo "Creating ars_aris_sandbox:"
  "$script_path/install_solr.sh" create-drupal-solr-core ars_aris_sandbox
}

main
