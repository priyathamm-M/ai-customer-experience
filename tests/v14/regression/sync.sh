#!/bin/bash
# Copies the working tree of the plugin (as packaged) into a test site: sync.sh <site_dir>
rsync -a --delete --exclude .git --exclude tests --exclude docs --exclude bin --exclude dist --exclude .github --exclude vendor-dev /home/claude/ai-customer-experience/ "$1/wp-content/plugins/ai-customer-experience/"
