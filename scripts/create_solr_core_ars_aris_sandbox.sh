#!/usr/bin/env bash

set -e

function main() {
  check_dependencies
  create_ars_aris_sandbox
}

function check_dependencies() {
  echo "Creating Solr core with the name ars_aris_sandbox with Drupal configuration:"
  if [[ -f $HOME/install_solr.sh ]]; then
    continue
  else
    echo "The install_solr.sh script was not found. Please place it in the $HOME directory and try again."
    exit 1
  fi
}

function create_ars_aris_sandbox() {
  echo "Creating Solr core with the name ars_aris_sandbox with Drupal Search API configuration:"
  "$HOME/install_solr.sh create-drupal-solr-core ars_aris_sandbox"
}

main
