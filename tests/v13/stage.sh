#!/bin/bash
# Stages the plugin working tree (as packaged, without tests/docs) at /tmp/aicxa-wip/ai-customer-experience.
mkdir -p /tmp/aicxa-wip/ai-customer-experience
rsync -a --delete --exclude .git --exclude tests --exclude docs --exclude bin --exclude dist --exclude .github --exclude phpcs.xml --exclude README.md /home/claude/ai-customer-experience/ /tmp/aicxa-wip/ai-customer-experience/
echo /tmp/aicxa-wip/ai-customer-experience
