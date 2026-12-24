#!/usr/bin/env bash
# Shared guards for disposable CI environments. Sourcing creates nothing.

bfng_require_instance_authorization() {
    if [[ "${GITHUB_ACTIONS:-}" != 'true' && "${BFNG_LOCAL_INSTANCE_AUTHORIZATION:-}" != 'GILLES_FORMALLY_AUTHORIZED_THIS_CREATION' ]]; then
        echo 'Instance creation refused: use GitHub Actions or obtain Gilles formal authorization for this specific local creation.' >&2
        return 1
    fi
}

bfng_assert_compat_mode() {
    local db_container="$1" prefix="$2" mode="$3" require_bf="${4:-1}" expected=0
    [[ "${prefix}" =~ ^[a-zA-Z0-9_]+$ ]] || return 1
    case "${mode}" in
        pure) expected=0 ;;
        enabled) expected=1 ;;
        *) echo "Unknown compatibility test mode: ${mode}" >&2; return 1 ;;
    esac
    local selector="type = 'plugin' AND ((folder = 'behaviour' AND element IN ('compat', 'compat6')) OR (folder = 'system' AND element = 'bfcompat'))"
    local counts
    counts="$(docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla -e \
        "SELECT CONCAT(SUM(enabled <> ${expected}), '|', SUM(folder = 'behaviour' AND element = 'compat6'), '|', SUM(folder = 'system' AND element = 'bfcompat')) FROM ${prefix}extensions WHERE ${selector};")"
    if [[ "${counts}" != "0|1|${require_bf}" ]]; then
        echo "Compatibility mode assertion failed (${mode}): ${counts}; expected 0|1|${require_bf}." >&2
        return 1
    fi
    echo "Verified compatibility mode: ${mode}"
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -N -ujoomla joomla -e \
        "SELECT CONCAT(folder, '/', element, '=', enabled) FROM ${prefix}extensions WHERE ${selector} ORDER BY folder, element;"
}

bfng_set_compat_mode() {
    local web_container="$1" db_container="$2" prefix="$3" mode="$4" require_bf="${5:-1}" expected=0
    [[ "${prefix}" =~ ^[a-zA-Z0-9_]+$ ]] || return 1
    case "${mode}" in
        pure) expected=0 ;;
        enabled) expected=1 ;;
        *) echo "Unknown compatibility test mode: ${mode}" >&2; return 1 ;;
    esac
    docker exec -e MYSQL_PWD=joomla "${db_container}" mysql -ujoomla joomla -e \
        "UPDATE ${prefix}extensions SET enabled = ${expected} WHERE type = 'plugin' AND ((folder = 'behaviour' AND element IN ('compat', 'compat6')) OR (folder = 'system' AND element = 'bfcompat'));"
    bfng_assert_compat_mode "${db_container}" "${prefix}" "${mode}" "${require_bf}"
    # A cached enabled-plugin list must never hide the requested mode.
    docker exec -e HTTP_HOST=localhost "${web_container}" php /var/www/html/cli/joomla.php cache:clean --no-interaction
}
