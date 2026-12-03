#!/bin/bash

# Run release script
#bash bin/i18n.sh
#
# Generates/updates the .pot, .po, .mo and JS .json translation files for the
# core locales (all BSF Top 20 locales with --all-langs). Run at release time.
# New locales are created automatically via msginit, so the .po files do not
# need to be committed.

# Always run from the plugin root so relative paths resolve.
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 1

# Core locales generated on every run, including the /i18n PR workflow.
# Format: <wp-locale-filename>:<msginit-locale>:<gptpo-script-suffix>
CORE_LANGS=(
    "de_DE:de_DE:de" "es_ES:es_ES:es" "fr_FR:fr_FR:fr" "it_IT:it_IT:it"
    "nl_NL:nl_NL:nl" "pl_PL:pl_PL:pl" "pt_PT:pt_PT:pt" "ja:ja_JP:ja"
)

# Remaining BSF Top 20 locales. These have never been generated and the
# machine translations are unreviewed, so they are excluded by default —
# opt in with `bash bin/i18n.sh --all-langs`.
EXTRA_LANGS=(
    "id_ID:id_ID:id" "pt_BR:pt_BR:ptbr" "ru_RU:ru_RU:ru" "tr_TR:tr_TR:tr"
    "zh_CN:zh_CN:zh" "ar:ar:ar" "sv_SE:sv_SE:sv"
    "vi:vi_VN:vi" "he_IL:he_IL:he" "th:th_TH:th" "el:el_GR:el" "cs_CZ:cs_CZ:cs"
)

LANGS=( "${CORE_LANGS[@]}" )
if [ "${1:-}" = "--all-langs" ]; then
    LANGS+=( "${EXTRA_LANGS[@]}" )
fi

# Run textdomain updates and generate the POT file
echo "Running textdomain update and POT file generation..."
npm run makepot

# Create a .po for any target locale that does not exist yet.
echo "Ensuring .po files exist for all target locales..."
for entry in "${LANGS[@]}"; do
    IFS=: read -r file loc _ <<< "$entry"
    po="languages/sureforms-${file}.po"
    if [ ! -f "$po" ]; then
        echo "  creating $po ($loc)"
        msginit --input=languages/sureforms.pot --output="$po" --locale="$loc" --no-translator || exit 1
    fi
done

# Update PO files
echo "Updating PO files..."
npm run i18n:po

# Translate using GPT-PO (only empty msgstr entries are filled).
echo "Translating PO files using GPT-PO..."
for entry in "${LANGS[@]}"; do
    IFS=: read -r _ _ gptpo <<< "$entry"
    npm run "i18n:gptpo:${gptpo}"
done

# Update PO files again after translation
echo "Updating PO files again..."
npm run i18n:po

# Generate MO files
echo "Generating MO files..."
npm run i18n:mo

# Generate JSON translation files
echo "Generating JSON translation files..."
npm run i18n:json

echo "All commands executed successfully."
