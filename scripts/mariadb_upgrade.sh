#!/usr/bin/env bash

# MariaDB Upgrade documentation: https://mariadb.com/docs/server/server-management/install-and-upgrade-mariadb/upgrading/mariadb-community-server-upgrade-paths/upgrading-from-mariadb-11-4-to-mariadb-11-8

# Stop when an error is reported.
set -e

# Set the MariaDB version. Let's only use LTS versions.
# version="11.8"

function main() {
  remove_old_mariadb_server
  install_apt_repo
  install_mariadb
  configure_mariadb
  upgrade_databases
}

function remove_old_mariadb_server() {
  echo "Remove the existing MariaDB Server but leave the data intact:"
  sudo apt-get -y remove mariadb-server
}

function install_apt_repo() {
  echo "Install Aptitude repository for MariaDB:"
  sudo apt-get install apt-transport-https curl
  sudo mkdir -p /etc/apt/keyrings
  sudo curl -o /etc/apt/keyrings/mariadb-keyring.pgp 'https://mariadb.org/mariadb_release_signing_key.pgp'
  sudo touch /etc/apt/sources.list.d/mariadb.sources

  echo "Create the sources.list.d/mariadb.sources file with the following content:"
sudo cat <<EOF | sudo tee /etc/apt/sources.list.d/mariadb.sources
# MariaDB 11.8 repository list - created 2025-12-01 17:20 UTC
# https://mariadb.org/download/
X-Repolib-Name: MariaDB
Types: deb
# deb.mariadb.org is a dynamic mirror if your preferred mirror goes offline. See https://mariadb.org/mirrorbits/ for details.
# URIs: https://deb.mariadb.org/11.8/ubuntu
URIs: https://mirrors.accretive-networks.net/mariadb/repo/11.8/ubuntu
Suites: focal
Components: main main/debug
Signed-By: /etc/apt/keyrings/mariadb-keyring.pgp
EOF

  echo "Create the /etc/apt/sources.list.d/mariadb.list file with the following content:"
sudo cat <<EOF | sudo tee /etc/apt/sources.list.d/mariadb.list
# MariaDB 11.8 repository list - created 2025-12-01 17:20 UTC
# https://mariadb.org/download/
# deb.mariadb.org is a dynamic mirror if your preferred mirror goes offline. See https://mariadb.org/mirrorbits/ for details.
# deb [signed-by=/etc/apt/keyrings/mariadb-keyring.pgp] https://deb.mariadb.org/11.8/ubuntu focal main
deb [signed-by=/etc/apt/keyrings/mariadb-keyring.pgp] https://mirrors.accretive-networks.net/mariadb/repo/11.8/ubuntu focal main
# deb-src [signed-by=/etc/apt/keyrings/mariadb-keyring.pgp] https://mirrors.accretive-networks.net/mariadb/repo/11.8/ubuntu focal main  
EOF
}

function install_mariadb() {
  echo "Install MariaDB 11.8 LTS using new Apt repository:"
  sudo apt-get update
  sudo apt-get -y install mariadb-server
}

function configure_mariadb() {
  echo "Custom query code in our Drupal application requires a larger max_allowed_packet variable value. Complete the following:"
  sudo echo "[mariadbd]" | sudo tee /etc/mysql/conf.d/local.cnf
  sudo echo "max_allowed_packet=256M" | sudo tee -a /etc/mysql/conf.d/local.cnf

  echo "Verify the line line has been appended to the local.cnf file:"
  cat /etc/mysql/conf.d/local.cnf

  echo "Restart MariaDB to apply configuration:"
  sudo systemctl restart mariadb.service

  echo "Check the status of MariaDB to make sure the configuration was accepted:"
  sudo  systemctl status mariadb.service
}

function upgrade_databases() {
  echo "Upgrade MariaDB using mariadb-upgrade:"
  sudo mariadb-upgrade --user="root" --password --host="localhost" --port="3306"
}

main
