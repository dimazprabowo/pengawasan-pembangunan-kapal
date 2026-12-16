#!/bin/bash

# PARAMETERS:
# - CI_PROJECT_NAME

echo "\n ----------------------- PURGE APPLICATION ----------------------- \n"

cd /home/administrator || exit 1

if [ ! -d "$CI_PROJECT_NAME" ]; then
    exit 0
fi

echo "\n Removing previous containers..."
cd ${CI_PROJECT_NAME} || exit 1
# --profile '*' selects every profile, including ones .env currently disables.
# Measured: with postgres switched off (central server), a plain `down` leaves its
# container running and `--remove-orphans` does not catch it either — the stale
# container then holds the name and the network while the rm -rf below deletes its
# data from under it.
sudo docker compose --profile '*' down

echo "\n Unset Git safe.directory..."
git config --global --unset-all safe.directory /home/administrator/${CI_PROJECT_NAME} || true

cd ..
echo "\n Removing previous clone..."
# No chmod needed first — sudo rm can remove the tree regardless of its mode.
sudo rm -rf ./${CI_PROJECT_NAME}
