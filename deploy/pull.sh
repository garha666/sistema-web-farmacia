#!/usr/bin/env bash
set -euo pipefail
umask 022
: "${PILOT_DIR:?}" "${PILOT_PROJECT:?}" "${PILOT_ENV:?}" "${PILOT_COMPOSE:?}" "${PILOT_ORIGIN:?}"
cd "$PILOT_DIR"
exec 9>deploy.lock
flock -n 9 || exit 0
repo=garha666/sistema-web-farmacia
url="https://github.com/$repo.git"
sha=$(git ls-remote --exit-code "$url" refs/heads/main | cut -f1)
[[ $sha =~ ^[a-f0-9]{40}$ ]] || exit 1
if [[ -f deployed && $(cat deployed) == "$sha" ]]; then exit 0; fi
api="https://api.github.com/repos/$repo/actions/workflows/ci.yml/runs"
runs=$(curl --max-time 30 -fsS "$api?branch=main&event=push&head_sha=$sha&per_page=1")
if ! jq -e --arg sha "$sha" '.workflow_runs[0] | .head_sha==$sha and .event=="push" and .head_branch=="main" and .conclusion=="success"' <<<"$runs" >/dev/null; then
    echo "Pendiente de CI: $sha"
    exit 0
fi
[[ -s $PILOT_ENV && $PILOT_ENV == /* ]]
case "$PILOT_COMPOSE" in compose.yaml|compose.rds.yaml) ;; *) exit 1 ;; esac
release=$(mktemp -d "$PWD/release.XXXXXXXX")
trap 'rm -rf -- "$release"' EXIT
git clone --quiet --depth 1 --single-branch --branch main "$url" "$release"
[[ $(git -C "$release" rev-parse HEAD) == "$sha" ]]
dc=(docker compose --project-name "$PILOT_PROJECT" --env-file "$PILOT_ENV" -f "$release/$PILOT_COMPOSE")
"${dc[@]}" config --quiet
"${dc[@]}" build app web
[[ $(git ls-remote --exit-code "$url" refs/heads/main | cut -f1) == "$sha" ]]
trap - EXIT
if [[ $PILOT_COMPOSE == compose.yaml ]]; then
    "${dc[@]}" up -d --no-recreate --wait db
fi
"${dc[@]}" run --rm --no-deps -T app php artisan migrate --force
"${dc[@]}" up -d --no-deps --wait app web
for path in up login; do
    code=$(curl -sS --retry 5 --retry-connrefused --max-time 15 -o /dev/null -w '%{http_code}' "$PILOT_ORIGIN/$path")
    [[ $code == 200 ]]
done
rm -rf -- "$PWD/$sha"
mv "$release" "$PWD/$sha"
echo "$PWD/$sha" > active-release
echo "$sha" > deployed.tmp
mv deployed.tmp deployed
echo "Desplegado: $sha"
