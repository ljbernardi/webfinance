#!/bin/sh
# Cria a tag e a release da versão atual com o ZIP. Roda no GitHub Actions (.github/workflows/ci.yml).
# Sem .github/release-notes/vX.Y.Z.md, ou se a release já existe, não faz nada.
set -eu
cd "$(dirname "$0")/.."
V=$(sed -n "s/.*VERSION = '\(.*\)'.*/\1/p" app/src/App.php); TAG="v$V"
NOTES=".github/release-notes/$TAG.md"
if [ ! -f "$NOTES" ]; then echo "$TAG: sem $NOTES, nada a publicar."; exit 0; fi
if gh release view "$TAG" >/dev/null 2>&1; then echo "$TAG: a release já existe."; exit 0; fi
# Uma tag criada antes pode apontar para outro código: melhor parar do que publicar um ZIP diferente dela.
if gh api "repos/$GH_REPO/git/ref/tags/$TAG" >/dev/null 2>&1; then echo "$TAG: a tag já existe, sem release. Confira antes de publicar."; exit 1; fi
sh tools/build.sh
(cd dist && sha256sum "gerenciador-financeiro-$V.zip" > SHA256SUMS)
gh release create "$TAG" "dist/gerenciador-financeiro-$V.zip" dist/SHA256SUMS --target "$GITHUB_SHA" --title "$TAG" --notes-file "$NOTES"
