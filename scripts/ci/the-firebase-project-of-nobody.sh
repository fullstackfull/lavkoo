#!/usr/bin/env bash
# Gives a build of a test a Firebase project that does not exist, so that nothing it does is counted in the shop's own.
#
#   scripts/ci/the-firebase-project-of-nobody.sh <the app's google-services.json>
#
# Only the names of the app's packages are kept, because the build looks for them. The key has the shape the library checks and opens nothing.
set -euo pipefail

file="${1:?the google-services.json of the app}"
nobody="$(jq '
    .project_info = {project_number: "1", project_id: "nobody", storage_bucket: "nobody.invalid"}
    | .client |= map({
        client_info: {
            mobilesdk_app_id: "1:1:android:1",
            android_client_info: {package_name: .client_info.android_client_info.package_name}
        },
        oauth_client: [],
        api_key: [{current_key: ("AIza" + "0" * 35)}],
        services: {appinvite_service: {other_platform_oauth_client: []}}
    })' "$file")"
printf '%s\n' "$nobody" > "$file"
