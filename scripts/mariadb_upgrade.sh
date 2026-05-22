#!/usr/bin/env bash

# This script installs and configures or upgrades and configures MariaDB 11.8 LTS server and client on WSL Ubuntu 22.04. 
# See documentation for details: https://mariadb.org/download/?t=repo-config&d=22.04+%22jammy%22&v=11.8&r_m=accretive

# Stop when an error is reported.
set -e

function main() {
  echo "To install MariaDB 11.8 LTS enter 1."
  echo "To upgrade to MariaDB 11.8 LTS from a previous version enter 2."
  echo "Enter Q to exit."
  read -erp "Enter selection 1, 2, or Q: " select

  if [[ $select == '1' ]]; then 
    install_apt_repo "$@"
    install_mariadb "$@"
    configure_mariadb "$@"
    secure_install "$@"
  elif [[ $select == '2' ]]; then
    remove_old_mariadb_server "$@"
    install_apt_repo "$@"
    install_mariadb "$@"
    configure_mariadb "$@"    
    upgrade_databases "$@"
  elif [[ $select == 'Q' ]] || [[ $select == 'q' ]]; then
    echo "Exit"
    return 0
  else
    echo "Please try again..."
    return 0
  fi
}

function install_apt_repo() {
  echo "Install Aptitude repository for MariaDB:"
  sudo apt-get update
  sudo apt-get install -y apt-transport-https curl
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
  sudo systemctl --no-pager status mariadb.service
}

function secure_install() {
  echo "Performing MariaDB secure installation:"
  sudo mariadb-secure-installation
}

function remove_old_mariadb_server() {
  echo "Remove the existing MariaDB Server but leave the data intact:"
  sudo apt-get -y remove mariadb-server
}

function upgrade_databases() {
  echo "Upgrade MariaDB using mariadb-upgrade:"
  sudo mariadb-upgrade --user="root" --password --host="localhost" --port="3306"
}

main "$@"
