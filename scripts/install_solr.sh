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
  uninstall_solr
  install_java
  make_solr_tmp
  download_solr
  install_solr
  # create_solr_core # The manually_create_solr_core must be disabled.
  manually_create_solr_core # The create_solr_core function call must disabled. This the default for now.
}

function uninstall_solr() {
  if [ -f /etc/init.d/solr ]; then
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
  fi
}

function install_java() {
  echo "Install OpenJDK 17 JRE as required by Solr 9:"
  sudo apt-get -y install openjdk-17-jre
}

function make_solr_tmp() {
  echo "Create ~ ${HOME}/solr/ directory for download if it does not exist."
  if [ ! -d "${HOME}/solr/" ]; then 
    mkdir -p "${HOME}/solr/"
  fi
}

function download_solr() {
  echo "Download Apache Solr:"
  if [ ! -f "${HOME}/solr/solr-${version}.tgz" ]; then
    curl -L -o "${HOME}/solr/solr-${version}.tgz" "https://www.apache.org/dyn/closer.lua/solr/solr/${version}/solr-${version}.tgz?action=download"
  fi

  echo "Decompress Solr:"
  tar --totals  --directory="${HOME}/solr/" -xf "${HOME}/solr/solr-${version}.tgz"

  echo "Make Solr files executable:"
  sudo chmod -vR 775 "${HOME}/solr/"
}

function install_solr() {
  echo "Execute Solr installation script as root user:"
  sudo -u root "${HOME}/solr/solr-${version}/bin/install_solr_service.sh" "${HOME}/solr/solr-${version}.tgz"

  # As of version 9.8.0 the configuration library is disable by default: 
  # https://www.drupal.org/project/search_api_solr/issues/3508084#comment-15997388
  # We enable it in the Solr provided startup script for Drupal Search API.
  # Be careful the line is not added twice, duplicated, or was not appended to the solr.in.sh.
  echo "Enable config.lib:"
  sudo echo 'SOLR_OPTS="$SOLR_OPTS -Dsolr.config.lib.enabled=true"' | sudo tee --append /etc/default/solr.in.sh
  sudo echo 'SOLR_MODULES="extraction,langid,ltr,analysis-extras"' sudo tee -a /etc/default/solr.in.sh
  # We should probably change the IP to an IP that is only available on the VPN for SOLR_JETTY_HOST value.
  sudo echo 'SOLR_JETTY_HOST="0.0.0.0"' | sudo tee -a /etc/default/solr.in.sh

  echo "Restart Solr using systemctl:"
  sudo systemctl restart solr.service
}

function create_solr_core() {
  echo "Copy Search API configuration from Drupal project:"
  sudo  mkdir /opt/solr/ars-aris-conf/
  sudo cp -vrf /var/www/html/ars.usda.gov/solr_9.x_config/ /opt/solr/ars-aris-conf/
  sudo mv -v /opt/solr/ars-aris-conf/solr_9.x_config /opt/solr/ars-aris-conf/conf

  echo "Set file permissions for solr user:"
  sudo chown -vR solr:solr /var/solr/

  echo "Create Solr Core for ARS:"
  sudo -u solr /opt/solr/bin/solr create_core -c usda_ars_aris -d /opt/solr/ars-aris-conf -n usda_ars_aris
}

function manually_create_solr_core() {
  echo "Create Solr Core for ARS:"
  sudo -u solr /opt/solr/bin/solr create_core -c usda_ars_aris

  if [ -d /var/www/html/ars.usda.gov/solr_9.x_config ]; then  
    echo "Move aside the automatically created configuration:"
    sudo mv /var/solr/data/usda_ars_aris/conf /var/solr/data/usda_ars_aris/conf_orig
 
    echo "Copy Search API configuration from Drupal project:"
    sudo cp -vrf /var/www/html/ars.usda.gov/solr_9.x_config /var/solr/data/usda_ars_aris/
    sudo mv -v /var/solr/data/usda_ars_aris/solr_9.x_config /var/solr/data/usda_ars_aris/conf
  else
    echo "Drupal Search API Solr configuration was not found. Please copy Drupal Search API to /var/www/html/ars.usda.gov/solr_9.x_config and run this function again."
  fi
  echo "Set file permissions for solr user:"
  sudo chown -R solr:solr /var/solr/
}

main
