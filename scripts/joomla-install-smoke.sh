#!/usr/bin/env bash

set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/joomla-compat-mode.sh"
bfng_require_instance_authorization

archive="${1:?Usage: scripts/joomla-install-smoke.sh path/to/package.zip}"
contentbuilder_archive="${CONTENTBUILDER_ARCHIVE:-}"
joomla_image="${JOOMLA_IMAGE:-joomla:6.2.2-php8.4-apache}"
mysql_image="${MYSQL_IMAGE:-mysql:8.4}"
run_id="${GITHUB_RUN_ID:-local}-$$"
network="bfng-smoke-${run_id}"
db_container="bfng-smoke-db-${run_id}"
web_container="bfng-smoke-web-${run_id}"
container_archive="/tmp/com_breezingformsng.zip"

cleanup() {
    local exit_status=$?

    if [[ "${exit_status}" -ne 0 ]]; then
        echo "Smoke test failed - dumping container state for diagnosis:" >&2
        docker ps -a --filter "name=${web_container}" --filter "name=${db_container}" >&2 || true
        docker logs "${web_container}" >&2 || true
        docker logs "${db_container}" >&2 || true
        # The Joomla logs hold the installer and component errors, among them
        # breezingforms_install.log written by script.php.
        docker exec "${web_container}" sh -c '
            for log in /var/www/html/administrator/logs/*; do
                [ -f "${log}" ] || continue
                echo "===== ${log} (last 200 lines)"
                tail -n 200 "${log}"
            done
        ' >&2 || true
    fi

    if [[ "${KEEP_SMOKE_CONTAINERS:-0}" == "1" ]]; then
        echo "Smoke containers kept: ${web_container}, ${db_container}; network: ${network}" >&2
        echo "Remove them with: docker rm -f -v ${web_container} ${db_container} && docker network rm ${network}" >&2
        return "${exit_status}"
    fi

    # -v also removes the anonymous volumes both images declare; named volumes are left alone.
    docker rm -f -v "${web_container}" "${db_container}" >/dev/null 2>&1 || true
    docker network rm "${network}" >/dev/null 2>&1 || true
    return "${exit_status}"
}
trap cleanup EXIT

docker network create "${network}" >/dev/null

docker run -d \
    --name "${db_container}" \
    --network "${network}" \
    -e MYSQL_DATABASE=joomla \
    -e MYSQL_USER=joomla \
    -e MYSQL_PASSWORD=joomla \
    -e MYSQL_ROOT_PASSWORD=root \
    "${mysql_image}" >/dev/null

mysql_ready=0
for _ in $(seq 1 60); do
    if docker exec -e MYSQL_PWD=root "${db_container}" mysqladmin ping -uroot --silent >/dev/null 2>&1; then
        mysql_ready=1
        break
    fi
    sleep 2
done

if [[ "${mysql_ready}" -ne 1 ]]; then
    echo "MySQL did not become ready within 120s - dumping container state for diagnosis:" >&2
    docker ps -a --filter "name=${db_container}" >&2 || true
    docker logs "${db_container}" >&2 || true
    exit 1
fi

docker run -d \
    --name "${web_container}" \
    --network "${network}" \
    -e JOOMLA_DB_HOST="${db_container}" \
    -e JOOMLA_DB_USER=joomla \
    -e JOOMLA_DB_PASSWORD=joomla \
    -e JOOMLA_DB_NAME=joomla \
    -e JOOMLA_SITE_NAME="BreezingForms NG Smoke Test" \
    -e JOOMLA_ADMIN_USER="Smoke Administrator" \
    -e JOOMLA_ADMIN_USERNAME=smokeadmin \
    -e JOOMLA_ADMIN_PASSWORD='Smoke-Test-123!' \
    -e JOOMLA_ADMIN_EMAIL=smoke@example.invalid \
    -e JOOMLA_INSTALLATION_DISABLE_LOCALHOST_CHECK=1 \
    "${joomla_image}" >/dev/null

joomla_ready=0
for _ in $(seq 1 90); do
    if docker exec "${web_container}" test -f /var/www/html/configuration.php; then
        joomla_ready=1
        break
    fi
    sleep 2
done

if [[ "${joomla_ready}" -ne 1 ]]; then
    echo "Joomla did not finish installing within 180s - dumping container state for diagnosis:" >&2
    docker ps -a --filter "name=${web_container}" >&2 || true
    docker logs "${web_container}" >&2 || true
    exit 1
fi

for _ in $(seq 1 60); do
    if docker exec "${web_container}" php -r '
        exit(@file_get_contents("http://127.0.0.1/index.php") === false ? 1 : 0);
    '; then
        break
    fi
    sleep 2
done

docker exec "${web_container}" php -r '
    exit(@file_get_contents("http://127.0.0.1/index.php") === false ? 1 : 0);
'

table_prefix="$(
    docker exec -e HTTP_HOST=localhost "${web_container}" php -r '
        require "/var/www/html/configuration.php";
        $config = new JConfig();
        echo $config->dbprefix;
    '
)"

bfng_set_compat_mode "${web_container}" "${db_container}" "${table_prefix}" pure 0

docker cp "${archive}" "${web_container}:${container_archive}" >/dev/null

if [[ -n "${contentbuilder_archive}" ]]; then
    contentbuilder_container_archive="/tmp/com_contentbuilderng.zip"
    docker cp "${contentbuilder_archive}" "${web_container}:${contentbuilder_container_archive}" >/dev/null
    docker exec -e HTTP_HOST=localhost "${web_container}" php /var/www/html/cli/joomla.php extension:install \
        --path="${contentbuilder_container_archive}" \
        --live-site=http://localhost \
        --no-interaction
fi

docker exec -e HTTP_HOST=localhost "${web_container}" php /var/www/html/cli/joomla.php extension:install \
    --path="${container_archive}" \
    --live-site=http://localhost \
    --no-interaction

bfng_set_compat_mode "${web_container}" "${db_container}" "${table_prefix}" pure

for theme_file in themes/default/theme.css themes/aqua/theme.css themes-bootstrap5/vcmb_j5b/theme.css; do
    if ! docker exec "${web_container}" test -f "/var/www/html/media/com_breezingformsng/${theme_file}"; then
        echo "Installed package is missing /media/com_breezingformsng/${theme_file}." >&2
        exit 1
    fi
done

component_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'component' AND element = 'com_breezingformsng';"
)"

if [[ "${component_count}" -ne 1 ]]; then
    echo "BreezingForms NG component registration was not found." >&2
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT extension_id, type, element, name FROM \`${table_prefix}extensions\` WHERE element LIKE '%breezingform%' OR name LIKE '%BreezingForms%';" >&2
    exit 1
fi

if [[ -n "${contentbuilder_archive}" ]]; then
    contentbuilder_count="$(
        docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
            -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'component' AND element = 'com_contentbuilderng';"
    )"

    if [[ "${contentbuilder_count}" -ne 1 ]]; then
        echo "ContentBuilder NG component registration was not found." >&2
        exit 1
    fi

    contentbuilder_forms_table_count="$(
        docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
            -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '${table_prefix}contentbuilderng_forms';"
    )"

    if [[ "${contentbuilder_forms_table_count}" -ne 1 ]]; then
        echo "ContentBuilder NG forms table was not installed correctly." >&2
        exit 1
    fi

    # Exercise the packaged BFNG ContentBuilder SQL loaders against the real
    # Joomla database API. The temporary row is removed before the smoke test
    # continues, so this does not alter the installed test fixture.
    docker exec "${web_container}" php -r '
        define("_JEXEC", 1);
        require "/var/www/html/includes/defines.php";
        require "/var/www/html/includes/framework.php";
        $container = \Joomla\CMS\Factory::getContainer();
        $container->alias("session.web", "session.web.site")
            ->alias("session", "session.web.site")
            ->alias("JSession", "session.web.site")
            ->alias(\Joomla\CMS\Session\Session::class, "session.web.site")
            ->alias(\Joomla\Session\Session::class, "session.web.site")
            ->alias(\Joomla\Session\SessionInterface::class, "session.web.site");
        $app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
        \Joomla\CMS\Factory::$application = $app;
        require "/var/www/html/administrator/components/com_contentbuilderng/src/Helper/RuntimeContextHelper.php";
        require "/var/www/html/components/com_breezingformsng/src/Service/Rendering/ContentBuilderFormMetadataLoader.php";
        require "/var/www/html/components/com_breezingformsng/src/Service/Rendering/ContentBuilderRecordLoader.php";
        require "/var/www/html/components/com_breezingformsng/src/Service/Rendering/ContentBuilderHydrationScriptBuilder.php";
        require "/var/www/html/components/com_breezingformsng/src/Service/Rendering/ContentBuilderFileSupportBuilder.php";
        require "/var/www/html/components/com_breezingformsng/src/Service/Rendering/ContentBuilderSignatureImageEncoder.php";
        require "/var/www/html/components/com_breezingformsng/src/Service/Integration/ContentBuilderInstallation.php";
        require "/var/www/html/components/com_breezingformsng/src/Support/processor_facade.php";

        $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $referenceId = 987654;
        $query = $db->createQuery()
            ->insert($db->quoteName("#__contentbuilderng_forms"))
            ->columns($db->quoteName(["type", "reference_id", "name", "published"]))
            ->values(implode(",", [
                $db->quote("com_breezingformsng"),
                $referenceId,
                $db->quote("BFNG smoke association"),
                1,
            ]));
        $db->setQuery($query);
        $db->execute();
        $formId = (int) $db->insertid();

        $sourceQuery = $db->createQuery()
            ->insert($db->quoteName("#__facileforms_forms"))
            ->columns($db->quoteName(["name", "title", "published", "template_code"]))
            ->values(implode(",", [
                $db->quote("BFNG smoke source"),
                $db->quote("BFNG smoke source"),
                1,
                $db->quote(""),
            ]));
        $db->setQuery($sourceQuery);
        $db->execute();
        $sourceId = (int) $db->insertid();

        try {
            $metadataLoader = new \Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ContentBuilderFormMetadataLoader($db);
            if (!in_array($formId, $metadataLoader->loadAssociatedFormIds($referenceId), true)) {
                throw new \RuntimeException("ContentBuilder association loader returned no inserted form");
            }
            $data = $metadataLoader->loadForm($formId);
            if (!is_array($data) || (int) ($data["reference_id"] ?? 0) !== $referenceId) {
                throw new \RuntimeException("ContentBuilder form data loader returned unexpected data");
            }

            $source = \CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory::getForm(
                "com_breezingformsng",
                $sourceId
            );
            if (!is_object($source)) {
                throw new \RuntimeException("ContentBuilder source factory returned no BFNG form");
            }
            $recordLoader = new \Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ContentBuilderRecordLoader(
                static function (string $sourceReferenceId, int $recordId, bool $publishedOnly, int $ownerId, bool $allLanguages) use ($source): array {
                    return (array) $source->getRecord($recordId, $publishedOnly, $ownerId, $allLanguages);
                }
            );
            if ($recordLoader->load(
                [
                    "reference_id" => $sourceId,
                    "published_only" => 0,
                    "own_only_fe" => 0,
                    "show_all_languages_fe" => 1,
                ],
                0,
                true,
                0,
                true,
                "record not found"
            ) !== []) {
                throw new \RuntimeException("ContentBuilder record loader returned an unexpected new-record payload");
            }

            $signatureDirectory = "/var/www/html/media/breezingforms/signatures";
            if (!is_dir($signatureDirectory) && !mkdir($signatureDirectory, 0775, true) && !is_dir($signatureDirectory)) {
                throw new \RuntimeException("Unable to create the ContentBuilder signature directory");
            }
            $signatureFileName = "bfng-smoke-" . getmypid() . ".png";
            $signaturePath = $signatureDirectory . "/" . $signatureFileName;
            file_put_contents($signaturePath, "BFNG smoke signature");

            try {
                $fileRecord = (object) [
                    "recElementId" => 701,
                    "recName" => "documents",
                    "recType" => "File Upload",
                    "recValue" => "existing.pdf\r\nsecond.jpg",
                ];
                $signatureRecord = (object) [
                    "recElementId" => 702,
                    "recName" => "signature",
                    "recType" => "Signature",
                    "recValue" => $signatureFileName,
                ];
                $hydrationBuilder = new \Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ContentBuilderHydrationScriptBuilder(
                    static fn (string $value): string => $value,
                    static fn (string $value, int $width, string $break, bool $cut): string => wordwrap($value, $width, $break, $cut)
                );
                $rendered = $hydrationBuilder->buildEditable(
                    [$fileRecord, $signatureRecord],
                    [],
                    true,
                    7,
                    $signatureDirectory
                );
                if (!str_contains($rendered["contentBuilderScript"], "cbFlashElemCnt[\"ff_elem701\"] = 2;")) {
                    throw new \RuntimeException("ContentBuilder file upload count was not rendered");
                }
                if (!str_contains($rendered["javascript"], "existing.pdf")
                    || !str_contains($rendered["javascript"], "data:image")
                    || !str_contains($rendered["javascript"], base64_encode("BFNG smoke signature"))) {
                    throw new \RuntimeException("ContentBuilder file or signature hydration was not rendered");
                }
            } finally {
                if (is_file($signaturePath)) {
                    unlink($signaturePath);
                }
            }
        } finally {
            $db->setQuery($db->createQuery()
                ->delete($db->quoteName("#__contentbuilderng_forms"))
                ->where($db->quoteName("id") . " = " . $formId));
            $db->execute();
            $db->setQuery($db->createQuery()
                ->delete($db->quoteName("#__facileforms_forms"))
                ->where($db->quoteName("id") . " = " . $sourceId));
            $db->execute();
        }
    '
fi

plugin_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'plugin' AND element = 'bfcompat' AND folder = 'system';"
)"

if [[ "${plugin_count}" -ne 1 ]]; then
    echo "The BreezingForms NG compatibility plugin was not installed correctly." >&2
    exit 1
fi

content_plugin_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'plugin' AND element = 'breezingformsng' AND folder = 'content' AND enabled = 1;"
)"

if [[ "${content_plugin_count}" -ne 1 ]]; then
    echo "The BreezingForms NG content plugin was not installed and enabled correctly." >&2
    exit 1
fi

privacy_plugin_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'plugin' AND element = 'breezingformsng' AND folder = 'privacy' AND enabled = 1;"
)"

if [[ "${privacy_plugin_count}" -ne 1 ]]; then
    echo "The BreezingForms NG privacy plugin was not installed and enabled correctly." >&2
    exit 1
fi

dropbox_plugin_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'plugin' AND element = 'dropbox' AND folder = 'breezingforms_addons' AND enabled = 0;"
)"

if [[ "${dropbox_plugin_count}" -ne 1 ]]; then
    # Optional integrations are installed turned off: the administrator enables the ones the site uses.
    echo "The BreezingForms NG Dropbox plugin was not installed (and turned off by default) correctly." >&2
    exit 1
fi

stripe_plugin_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'plugin' AND element = 'stripe' AND folder = 'breezingforms_addons' AND enabled = 1;"
)"

if [[ "${stripe_plugin_count}" -ne 1 ]]; then
    echo "The BreezingForms NG Stripe plugin was not installed and enabled correctly." >&2
    exit 1
fi

docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
    -e "UPDATE \`${table_prefix}extensions\` SET enabled = 0 WHERE type = 'plugin' AND element = 'stripe' AND folder = 'breezingforms_addons';"
stripe_disabled_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'plugin' AND element = 'stripe' AND folder = 'breezingforms_addons' AND enabled = 0;"
)"

if [[ "${stripe_disabled_count}" -ne 1 ]]; then
    echo "The BreezingForms NG Stripe plugin could not be disabled cleanly." >&2
    exit 1
fi

docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
    -e "UPDATE \`${table_prefix}extensions\` SET enabled = 1 WHERE type = 'plugin' AND element = 'stripe' AND folder = 'breezingforms_addons';"

action_log_extension_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}action_logs_extensions\` WHERE extension = 'com_breezingformsng';"
)"

if [[ "${action_log_extension_count}" -ne 1 ]]; then
    echo "BreezingForms NG was not registered in the User Actions Log." >&2
    exit 1
fi

# Component tables are prefixed facileforms_ (carried over from the
# original FacileForms/BreezingForms naming), not breezingformsng_.
table_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE '${table_prefix}facileforms_%';"
)"

if [[ "${table_count}" -lt 14 ]]; then
    echo "BreezingForms NG tables were not installed correctly: ${table_count} found (expected >= 14)." >&2
    exit 1
fi

# A real submission must survive a package update, not only the schema.
fixture_form_id="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "INSERT INTO \`${table_prefix}facileforms_forms\` (name, title, published) VALUES ('bfng-smoke-update-form', 'BFNG smoke update form', 1); SELECT LAST_INSERT_ID();"
)"
fixture_record_id="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "INSERT INTO \`${table_prefix}facileforms_records\` (submitted, form, title, name, browser) VALUES (UTC_TIMESTAMP(), ${fixture_form_id}, 'BFNG smoke update record', 'bfng-smoke-update-record', 'smoke'); SELECT LAST_INSERT_ID();"
)"

# Packaged SQL update files, oldest first: Joomla sets the schema version to
# the last one, whatever the manifest version says.
read -r first_update_version last_update_version < <(
    docker exec "${web_container}" php -r '
        $versions = array_map(
            static fn (string $file): string => basename($file, ".sql"),
            glob("/var/www/html/administrator/components/com_breezingformsng/sql/updates/mysql/*.sql")
        );
        usort($versions, "version_compare");
        echo reset($versions), " ", end($versions), PHP_EOL;
    '
)

# Put the install back into a pre-NG shape so the update has to migrate it,
# as on a site upgraded from an older package: legacy archived flag instead
# of the publication state, columns added since, a hardcoded legacy option
# and an older schema version.
docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla -e "
    ALTER TABLE \`${table_prefix}facileforms_records\`
        ADD \`archived\` TINYINT(1) NOT NULL DEFAULT '0',
        DROP \`state\`, DROP \`checked_out\`, DROP \`checked_out_time\`;
    UPDATE \`${table_prefix}facileforms_records\` SET \`archived\` = 1 WHERE id = ${fixture_record_id};
    INSERT INTO \`${table_prefix}facileforms_packages\` (id, name, title) VALUES ('bfng-smoke-category', 'bfng-smoke-category', 'Migrated smoke category');
    UPDATE \`${table_prefix}facileforms_forms\` SET package = 'bfng-smoke-category' WHERE id = ${fixture_form_id};
    INSERT INTO \`${table_prefix}facileforms_scripts\` (name, title, package) VALUES ('bfng-category-script', 'Category script', 'bfng-smoke-category');
    INSERT INTO \`${table_prefix}facileforms_pieces\` (name, title, package) VALUES ('bfng-category-piece', 'Category piece', 'bfng-smoke-category');
    ALTER TABLE \`${table_prefix}facileforms_forms\` DROP \`debug_mode\`, DROP \`version\`, DROP \`catid\`;
    ALTER TABLE \`${table_prefix}facileforms_scripts\` DROP \`unit_tests\`, DROP \`catid\`;
    ALTER TABLE \`${table_prefix}facileforms_pieces\` DROP \`unit_tests\`, DROP \`catid\`;
    ALTER TABLE \`${table_prefix}facileforms_transfer_operations\` DROP \`created\`;
    INSERT INTO \`${table_prefix}facileforms_transfer_operations\` (operation) VALUES ('00000000000000000000000000000001');
    UPDATE \`${table_prefix}facileforms_forms\` SET script1code = 'index.php?option=com_breezingforms&view=form' WHERE id = ${fixture_form_id};
    UPDATE \`${table_prefix}schemas\` AS s
        INNER JOIN \`${table_prefix}extensions\` AS e ON e.extension_id = s.extension_id
        SET s.version_id = '${first_update_version}'
        WHERE e.type = 'component' AND e.element = 'com_breezingformsng';"

# Exercise the update path: installing the package over the existing install
# must succeed without errors, migrate the legacy state and leave the same
# tables and registrations in place.
old_pdf_library="/var/www/html/administrator/components/com_breezingformsng/vendor/tecnickcom/tcpdf"
docker exec "${web_container}" mkdir -p "${old_pdf_library}"
docker exec "${web_container}" touch "${old_pdf_library}/tcpdf.php"
docker exec -e HTTP_HOST=localhost "${web_container}" php /var/www/html/cli/joomla.php extension:install \
    --path="${container_archive}" \
    --live-site=http://localhost \
    --no-interaction
bfng_assert_compat_mode "${db_container}" "${table_prefix}" pure
if docker exec "${web_container}" test -e "${old_pdf_library}"; then
    echo "Obsolete TCPDF library was not removed during update." >&2
    exit 1
fi

for list in forms scripts pieces; do
    category_extension='com_breezingformsng'
    [[ "${list}" == 'forms' ]] || category_extension="com_breezingformsng.${list}"
    filed="$(docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla -e \
        "SELECT COUNT(*) FROM ${table_prefix}facileforms_${list} i INNER JOIN ${table_prefix}categories c ON c.id = i.catid WHERE i.package = 'bfng-smoke-category' AND c.extension = '${category_extension}' AND c.title = 'Migrated smoke category';")"
    [[ "${filed}" == '1' ]] || { echo "Package-to-category migration failed for ${list}." >&2; exit 1; }
done

migrated_column_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME, COLUMN_NAME) IN (
            ('${table_prefix}facileforms_records', 'state'),
            ('${table_prefix}facileforms_records', 'checked_out'),
            ('${table_prefix}facileforms_records', 'checked_out_time'),
            ('${table_prefix}facileforms_forms', 'debug_mode'),
            ('${table_prefix}facileforms_forms', 'version'),
            ('${table_prefix}facileforms_scripts', 'unit_tests'),
            ('${table_prefix}facileforms_pieces', 'unit_tests'),
            ('${table_prefix}facileforms_transfer_operations', 'created'));"
)"
legacy_column_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '${table_prefix}facileforms_records' AND COLUMN_NAME = 'archived';"
)"

if [[ "${migrated_column_count}" -ne 8 || "${legacy_column_count}" -ne 0 ]]; then
    echo "Legacy schema migration failed during the update test: ${migrated_column_count}/8 columns restored, ${legacy_column_count} legacy column left." >&2
    exit 1
fi

migrated_data_count="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT
            (SELECT COUNT(*) FROM \`${table_prefix}facileforms_records\` WHERE id = ${fixture_record_id} AND state = 2)
            + (SELECT COUNT(*) FROM \`${table_prefix}facileforms_forms\` WHERE id = ${fixture_form_id} AND script1code = 'index.php?option=com_breezingformsng&view=form');"
)"

if [[ "${migrated_data_count}" -ne 2 ]]; then
    echo "Legacy data migration failed during the update test (archived record state or com_breezingforms option)." >&2
    exit 1
fi

claim_kept="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}facileforms_transfer_operations\` WHERE operation = '00000000000000000000000000000001' AND created IS NOT NULL;"
)"

if [[ "${claim_kept}" -ne 1 ]]; then
    echo "A transfer claim did not survive the update with a creation date." >&2
    exit 1
fi

schema_version="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT s.version_id FROM \`${table_prefix}schemas\` AS s INNER JOIN \`${table_prefix}extensions\` AS e ON e.extension_id = s.extension_id WHERE e.type = 'component' AND e.element = 'com_breezingformsng';"
)"

if [[ -z "${last_update_version}" || "${schema_version}" != "${last_update_version}" ]]; then
    echo "Database schema version does not match the last SQL update file: ${schema_version:-missing} != ${last_update_version:-missing}" >&2
    exit 1
fi

database_audit="$(
    docker exec -e HTTP_HOST=localhost "${web_container}" \
        php /var/www/html/cli/joomla.php maintenance:database \
        --live-site=http://localhost \
        --no-interaction 2>&1
)"
printf '%s\n' "${database_audit}"

if ! grep -Fq 'All database table structures are up to date.' <<< "${database_audit}"; then
    echo "Joomla database maintenance reported an extension schema problem." >&2
    exit 1
fi

if grep -Eq '(Warning|Deprecated|Notice|Fatal error):' <<< "${database_audit}"; then
    echo "Joomla database maintenance emitted a PHP warning." >&2
    exit 1
fi

table_count_after_update="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE '${table_prefix}facileforms_%';"
)"

if [[ "${table_count_after_update}" -ne "${table_count}" ]]; then
    echo "Table count changed after re-running the installer as an update: ${table_count} -> ${table_count_after_update}." >&2
    exit 1
fi

fixture_count_after_update="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "SELECT COUNT(*) FROM \`${table_prefix}facileforms_records\` WHERE id = ${fixture_record_id} AND form = ${fixture_form_id} AND name = 'bfng-smoke-update-record';"
)"

if [[ "${fixture_count_after_update}" -ne 1 ]]; then
    echo "Record fixture was not preserved by the package update." >&2
    exit 1
fi

# Render the installed content plugin through Joomla's article view.
docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
    -e "UPDATE \`${table_prefix}facileforms_forms\` SET template_code_processed = 'QuickMode', template_code = 'eyJhdHRyaWJ1dGVzIjogeyJpZCI6ICJiZlF1aWNrTW9kZVJvb3QifSwgInByb3BlcnRpZXMiOiB7InR5cGUiOiAicm9vdCIsICJ0aXRsZSI6ICJTbW9rZSBmb3JtIiwgIm5hbWUiOiAiYmZuZy1zbW9rZS11cGRhdGUtZm9ybSIsICJyb2xsb3ZlciI6IGZhbHNlLCAicm9sbG92ZXJDb2xvciI6ICIjZmZjIiwgInRvZ2dsZUZpZWxkcyI6ICIiLCAiZGVzY3JpcHRpb24iOiAiIiwgIm1haWxOb3RpZmljYXRpb24iOiBmYWxzZSwgIm1haWxSZWNpcGllbnQiOiAiIiwgInN1Ym1pdEluY2x1ZGUiOiB0cnVlLCAic3VibWl0TGFiZWwiOiAiU3VibWl0IiwgImNhbmNlbEluY2x1ZGUiOiBmYWxzZSwgImNhbmNlbExhYmVsIjogIlJlc2V0IiwgInBhZ2luZ0luY2x1ZGUiOiB0cnVlLCAicGFnaW5nTmV4dExhYmVsIjogIk5leHQiLCAicGFnaW5nUHJldkxhYmVsIjogIkJhY2siLCAidGhlbWUiOiAiZGVmYXVsdCIsICJ0aGVtZWJvb3RzdHJhcCI6ICIiLCAidGhlbWVib290c3RyYXBiZWZvcmUiOiAiIiwgInRoZW1lYm9vdHN0cmFwTGFiZWxUb3AiOiBmYWxzZSwgInRoZW1lYm9vdHN0cmFwVGhlbWVFbmdpbmUiOiAiYm9vdHN0cmFwIiwgInRoZW1lYm9vdHN0cmFwVXNlSGVyb1VuaXQiOiBmYWxzZSwgInRoZW1lYm9vdHN0cmFwVXNlV2VsbCI6IGZhbHNlLCAidGhlbWVib290c3RyYXBVc2VQcm9ncmVzcyI6IGZhbHNlLCAiZmFkZUluIjogZmFsc2UsICJsYXN0UGFnZVRoYW5rWW91IjogZmFsc2UsICJzdWJtaXR0ZWRTY3JpcHRDb25kaWR0aW9uIjogMCwgInN1Ym1pdHRlZFNjcmlwdENvZGUiOiAiIiwgInVzZUVycm9yQWxlcnRzIjogZmFsc2UsICJ1c2VEZWZhdWx0RXJyb3JzIjogdHJ1ZSwgInVzZUJhbGxvb25FcnJvcnMiOiBmYWxzZSwgImpvb21sYUhpbnQiOiBmYWxzZX0sICJjaGlsZHJlbiI6IFtdfQ==' WHERE name = 'bfng-smoke-update-form';"

fixture_article_id="$(
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
        -e "INSERT INTO \`${table_prefix}content\` (title, alias, introtext, \`fulltext\`, state, catid, created, modified, created_by, access, language, attribs, metadata, images, urls, metadesc) VALUES ('BFNG content plugin smoke', 'bfng-content-plugin-smoke', '{BreezingForms:bfng-smoke-update-form}', '', 1, (SELECT id FROM \`${table_prefix}categories\` WHERE extension = 'com_content' AND published = 1 ORDER BY id LIMIT 1), UTC_TIMESTAMP(), UTC_TIMESTAMP(), 0, 1, '*', '{}', '{}', '{}', '{}', ''); SELECT LAST_INSERT_ID();"
)"

docker exec -e BFNG_ARTICLE_ID="${fixture_article_id}" "${web_container}" php -r '
    $url = "http://127.0.0.1/index.php?option=com_content&view=article&id=" . getenv("BFNG_ARTICLE_ID");
    $html = file_get_contents($url);
    if ($html === false || str_contains($html, "{BreezingForms:") || !str_contains($html, "name=\"ff_form\"")) {
        fwrite(STDERR, "The installed content plugin did not render its form in an article.\n");
        exit(1);
    }
'

docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
    -e "UPDATE \`${table_prefix}extensions\` SET params = '{\"load_in_iframe\":1}' WHERE type = 'plugin' AND folder = 'content' AND element = 'breezingformsng';"

docker exec -e BFNG_ARTICLE_ID="${fixture_article_id}" "${web_container}" php -r '
    $url = "http://127.0.0.1/index.php?option=com_content&view=article&id=" . getenv("BFNG_ARTICLE_ID");
    $html = file_get_contents($url);
    if ($html === false || !str_contains($html, "class=\"breezingforms_iframe_plg\"") || !str_contains($html, "option=com_breezingformsng")) {
        fwrite(STDERR, "The installed content plugin did not render an iframe.\n");
        exit(1);
    }
'

docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla \
    -e "UPDATE \`${table_prefix}extensions\` SET params = '{\"load_in_iframe\":0}' WHERE type = 'plugin' AND folder = 'content' AND element = 'breezingformsng'; DELETE FROM \`${table_prefix}content\` WHERE id = ${fixture_article_id};"

# Frontend sanity check: the site must still render after installation
# (catches a fatal error in the system plugin or a broken menu item).
frontend_status="$(
    docker exec "${web_container}" php -r '
        $context = stream_context_create(["http" => ["ignore_errors" => true]]);
        file_get_contents("http://127.0.0.1/index.php", false, $context);
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match("#^HTTP/\\S+\\s+(\\d+)#", $header, $m)) {
                echo $m[1];
                break;
            }
        }
    '
)"

if [[ "${frontend_status}" != "200" ]]; then
    echo "Frontend did not respond with HTTP 200 after installation (got: ${frontend_status:-<empty>})." >&2
    exit 1
fi

# Exercise the installed Composer autoloader through the component's loader.
# This catches packages that are present in source but missing from a clean
# Joomla installation, including gregwar/captcha and tc-lib-pdf.
docker exec "${web_container}" php -r '
    define("_JEXEC", 1);
    define("JPATH_SITE", "/var/www/html");
    define("JPATH_ADMINISTRATOR", "/var/www/html/administrator");
    require "/var/www/html/administrator/components/com_breezingformsng/src/Helper/VendorHelper.php";
    \Vcmb\Component\BreezingformsNG\Administrator\Helper\VendorHelper::load();
    if (!class_exists(\Gregwar\Captcha\CaptchaBuilder::class) || !class_exists(\Com\Tecnick\Pdf\Tcpdf::class)) {
        exit(1);
    }
    require "/var/www/html/administrator/components/com_breezingformsng/src/Service/PdfDocument.php";
    if (!class_exists("\\Vcmb\\Component\\BreezingformsNG\\Administrator\\Service\\PdfDocument")) {
        exit(1);
    }
    $pdf = new \Vcmb\Component\BreezingformsNG\Administrator\Service\PdfDocument();
    $pdf->addDocumentPage();
    $pdf->renderHtml("BreezingForms NG smoke test");
    $pdfOutput = $pdf->getOutPDFString();
    if (!str_starts_with($pdfOutput, "%PDF-")) {
        exit(1);
    }
    $captcha = new \Gregwar\Captcha\CaptchaBuilder();
    $captcha->build(230, 80);
    exit(str_starts_with($captcha->get(), "\xFF\xD8\xFF") ? 0 : 1);
'

module_count="$(docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla -e "SELECT COUNT(*) FROM \`${table_prefix}extensions\` WHERE type = 'module' AND element = 'mod_breezingformsng' AND client_id = 0;")"
[[ "${module_count}" -eq 1 ]] || { echo 'Module registration missing or duplicated'; exit 1; }
fixture_module_id="$(docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla -e "INSERT INTO \`${table_prefix}modules\` (title, position, published, module, access, showtitle, params, client_id, language) VALUES ('BFNG module smoke', 'sidebar-right', 1, 'mod_breezingformsng', 1, 0, '{\"ff_mod_name\":\"bfng-smoke-update-form\",\"cache\":0}', 0, '*'); SELECT LAST_INSERT_ID();")"
docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla -e "INSERT INTO \`${table_prefix}modules_menu\` (moduleid, menuid) VALUES (${fixture_module_id}, 0);"
docker exec "${web_container}" php -r '
    $html = file_get_contents("http://127.0.0.1/index.php", false, stream_context_create(["http" => ["ignore_errors" => true]]));
    if ($html === false || !str_contains($html, "name=\"ff_form\"")) {
        fwrite(STDERR, "Module inline form render failed\n" . strip_tags((string) $html)); exit(1);
    }
'
docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla -e "UPDATE \`${table_prefix}modules\` SET params = '{\"ff_mod_name\":\"bfng-smoke-update-form\",\"ff_mod_frame\":1,\"cache\":0}' WHERE id = ${fixture_module_id};"
docker exec "${web_container}" php -r '
    $html = file_get_contents("http://127.0.0.1/index.php", false, stream_context_create(["http" => ["ignore_errors" => true]]));
    if ($html === false || !str_contains($html, "<iframe") || !str_contains($html, "ff_module_id=")) {
        fwrite(STDERR, "Module iframe render failed\n"); exit(1);
    }
'
echo 'Module installation, update, inline and iframe rendering passed.'

echo "Joomla installation, update, migration, database maintenance and frontend smoke tests passed."

bfng_assert_compat_mode "${db_container}" "${table_prefix}" pure
