#!/usr/bin/env bash

# Install and configure Solr 9 for use with Drupal Search API.
# Install OpenJDK 17 JRE as the Java requirement for Apache Solr: https://solr.apache.org/guide/solr/latest/deployment-guide/system-requirements.html#sources-for-java
# Drupal Search API Solr documentation: https://git.drupalcode.org/project/search_api_solr/-/blob/4.x/README.md
# To verify installation visit the URL: http://localhost:8983/solr/#/
# Peform an index using drush. Example commands:
# drush search-api:clear aris_public_data
# drush search-api:index aris_public_data

set -e

# Set the Solr release version.
version='9.10.1'

function main() {
  # Function calls depending on standard input.
  if [[ -z $1 ]] || [[ $1 == 'help' ]]; then
    echo "Usage options:"
    echo "1. Enter: '$0 install-solr' to install Apache Solr. "
    echo "2. Enter: '$0 install-solr create-drupal-solr-core solr_core_name' to install Solr and create a Solr core with a name of solr_core_name, and import Drupal Search API configuration."
    echo "3. Enter: '$0 install-solr create-solr-core solr_core_name' to install Solr and create a Solr core with a name of solr_core_name."
    echo "4. Enter: '$0 create-drupal-solr-core solr_core_name' to create a Solr core with the name of solr_core_name, import Drupal Search API configuration and skip the Solr installation."
    echo "5. Enter: '$0 create-solr-core solr_core_name' to create a Solr core with the name of solr_core_name and skip the Solr installation."
    echo "6. Enter: '$0 delete-core solr_core_name'"
    echo "7. Enter: '$0 uninstall-solr' to uninstall Solr and delete all Solr core(s)."
  fi

  if [[ $1 == 'install-solr' ]]; then
    install_solr "$@"
  fi

  if [[ $1 == 'create-solr-core' ]] || [[ $2 == 'create-solr-core' ]]; then
    create_solr_core "$@"
  fi

  if [[ $1 == 'create-drupal-solr-core' ]] || [[ $2 == 'create-drupal-solr-core' ]]; then
    create_drupal_solr_core "$@"
  fi

  if [[ $1 == 'delete-core' ]]; then
    delete_core "$@"
  fi

  if [[ $1 == 'uninstall-solr' ]]; then
    uninstall_solr "$@"
  fi
}

function install_java() {
  echo "Install OpenJDK 17 JRE as required by Solr 9:"
  sudo apt-get update
  sudo apt-get -y install openjdk-17-jre
}

function make_solr_tmp() {
  echo "Create ${HOME}/solr/ directory for download if it does not exist."
  if [[ ! -d "${HOME}/solr/" ]]; then 
    mkdir -p "${HOME}/solr/"
  fi
}

function download_solr() {
  echo "Download Apache Solr:"
  if [[ ! -f "${HOME}/solr/solr-${version}.tgz" ]]; then
    curl -L -o "${HOME}/solr/solr-${version}.tgz" "https://www.apache.org/dyn/closer.lua/solr/solr/${version}/solr-${version}.tgz?action=download"
  fi

  echo "Decompress Solr:"
  tar --totals  --directory="${HOME}/solr/" -xf "${HOME}/solr/solr-${version}.tgz"

  echo "Make Solr files executable:"
  sudo chmod -vR 775 "${HOME}/solr/"
}

function install_solr() {
  uninstall_solr
  install_java "$@"
  make_solr_tmp "$@"
  download_solr "$@"

  echo "Execute Solr installation script as root user:"
  sudo -u root "${HOME}/solr/solr-${version}/bin/install_solr_service.sh" "${HOME}/solr/solr-${version}.tgz"

  # As of version 9.8.0 the configuration library is disable by default: 
  # https://www.drupal.org/project/search_api_solr/issues/3508084#comment-15997388
  # We enable it in the Solr provided startup script for Drupal Search API.
  # Be careful that library configuration line was not added twice, duplicated, or was not appended to the solr.in.sh.
  echo "Enable config.lib:"
  sudo echo 'SOLR_OPTS="$SOLR_OPTS -Dsolr.config.lib.enabled=true"' | sudo tee --append /etc/default/solr.in.sh
  sudo echo 'SOLR_MODULES="extraction,langid,ltr,analysis-extras"' sudo tee -a /etc/default/solr.in.sh
  # For hardening, change the IP to an IP that is only available on the VPN for SOLR_JETTY_HOST value.
  sudo echo 'SOLR_JETTY_HOST="0.0.0.0"' | sudo tee -a /etc/default/solr.in.sh

  echo "Restart Solr using systemctl:"
  sudo systemctl restart solr.service
}

function create_solr_core() {
  if [[ $1 == 'install-solr' ]] && [[ $2 == 'create-solr-core' ]] && [[ -n $3 ]]; then
    local core_name="${3}"
  elif [[ $1 == 'create-solr-core' ]] && [[ -n $2  ]]; then
    local core_name="${2}"
  else
    echo "Error: Core name was not provided."
    echo "Please execute: '$0 create-solr-core solr_core_name'. to install Solr core."
    exit 1
  fi

  sudo -u solr /opt/solr/bin/solr create -c "$core_name"
  set_solr_file_permissions

  echo "Restart Solr using systemctl:"
  sudo systemctl restart solr.service
}

function create_drupal_solr_core() {
  if [[ $1 == 'install-solr' ]] && [[ $2 == 'create-drupal-solr-core' ]] && [[ -n $3 ]]; then
    local core_name="${3}"
  elif [[ $1 == 'create-drupal-solr-core' ]] && [[ -n $2  ]]; then
    local core_name="${2}"
  else
    echo "Error: Core name was not provided."
    echo "Please execute: '$0 create-drupal-solr-core solr_core_name'. to install Solr core for Drupal."
    exit 1
  fi

  if [[ -d $HOME/solr_9.x_config ]]; then
    echo "Create Solr Core $core_name and import Drupal Search API configuration:"
    sudo --user="solr" /opt/solr/bin/solr create --name="$core_name"

    echo "Move aside the automatically created configuration:"
    sudo mv "/var/solr/data/$core_name/conf" "/var/solr/data/$core_name/conf_orig"

    echo "Copy Search API Drupal configuration from $HOME/solr_9.x_config:"
    sudo cp -vrf "$HOME/solr_9.x_config" "/var/solr/data/${core_name}/"
    sudo mv -v "/var/solr/data/$core_name/solr_9.x_config" "/var/solr/data/$core_name/conf"

    set_solr_file_permissions

    echo "Restart Solr using systemctl:"
    sudo systemctl restart solr.service
  else
    echo "Missing Configuration"
    echo "Drupal Search API Solr configuration was not found."
    echo "Copy configuration directory to $HOME/solr_9.x_config and run $0 create-drupal-solr-core $core_name."
    exit 1
  fi

  echo "Restart Solr using systemctl:"
  sudo systemctl restart solr.service
}

function delete_core() {
  if [[ -n $2 ]]; then
    local core_name="${2}"
  else
    echo "Core name not provided."
    exit 1
  fi
  echo "Remove $core_name Solr Core:"
  sudo --user="solr" /opt/solr/bin/solr delete --name="$core_name"

  echo "Restart Solr using systemctl:"
  sudo systemctl restart solr.service
}

function uninstall_solr() {
  if [[ -f /etc/init.d/solr ]]; then
    echo "Stop solr service using systemctl:"
    sudo systemctl stop solr.service

    echo "Remove Solr starup script:"
    sudo rm /etc/default/solr.in.sh

    echo "Remove Solr home installation directory and symlink:"
    sudo rm -vrf /opt/solr/
    sudo rm -vrf /opt/solr-*

    echo "Remove Solr configuration, index data, and Solr core(s):"
    sudo rm -vrf /var/solr/

    echo "Remove Solr init.d executable:"
    sudo rm -vrf /etc/init.d/solr
    
    echo "OK Done"
  fi
}

function set_solr_file_permissions() {
  echo "Set file permissions for solr user:"
  sudo chown -R solr:solr /var/solr/
  echo "Okay done."
  exit 0
}

main "$@"
