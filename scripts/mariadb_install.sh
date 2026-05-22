#!/usr/bin/env bash

# This script installs and configures MariaDB 11.8 LTS server and client on WSL Ubuntu 22.04.

# See documentation for details: https://mariadb.com/docs/server/server-management/install-and-upgrade-mariadb/installing-mariadb/binary-packages/installing-mariadb-deb-files

# Stop when an error is reported.
set -e

# Set the MariaDB version. Let's only use LTS versions.
# version="11.8"

function main() {
  # @ToDo create logic to select install or upgrade by entering a number.
  install_apt_repo
  install_mariadb
  configure_mariadb
  secure_install
}

function install_apt_repo() {
  echo "Install Aptitude repository for MariaDB:"
  sudo apt-get install apt-transport-https curl
  sudo mkdir -p /etc/apt/keyrings
  sudo curl -o /etc/apt/keyrings/mariadb-keyring.asc 'https://mariadb.org/mariadb_release_signing_key.pgp'

  echo "Create the sources.list.d/mariadb.sources file with the following content:"
  sudo touch /etc/apt/sources.list.d/mariadb.sources
sudo cat <<EOF | sudo tee /etc/apt/sources.list.d/mariadb.sources
# MariaDB 11.8 repository list - created 2026-05-22 08:54 UTC
# https://mariadb.org/download/
X-Repolib-Name: MariaDB
Types: deb
# deb.mariadb.org is a dynamic mirror if your preferred mirror goes offline. See https://mariadb.org/mirrorbits/ for details.
# URIs: https://deb.mariadb.org/11.8/ubuntu
URIs: https://mirrors.accretive-networks.net/mariadb/repo/11.8/ubuntu
Suites: jammy
Components: main main/debug
Signed-By: /etc/apt/keyrings/mariadb-keyring.asc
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

function secure_install() {
  echo "MariaDB secure installation:"
  sudo mariadb-secure-installation
}

main
