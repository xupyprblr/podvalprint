#!/usr/bin/env bash
# Выполняется НА СЕРВЕРЕ хостинга (через ssh из .github/workflows/deploy.yml).
# Разворачивает архив с темой и плагинами в wp-content нужного сайта
# (и, для dev, статичные чек-листы в <корень сайта>/check-list).
#
# Аргументы: <target> <wp_path|""> <domain> <other_domain> <dry_run:0|1> <sha>
#   wp_path       — корень WordPress (папка с wp-content); пусто — найти по домену в пути
#                   (ровно одна установка, в пути которой есть домен, иначе — ошибка).
#   domain        — домен этого сайта, по нему ищется папка (podvalny.by / dev.podvalny.by).
#   other_domain  — домен второго сайта, его папки исключаются из поиска.
# Архив ждёт в ~/.podval-deploy/payload-<sha>.tgz.
#
# Каждая папка (themes/podval-theme, plugins/<имя>) заменяется целиком переименованием,
# прежняя версия остаётся в ~/.podval-deploy/backup-<target>/ до следующего деплоя.
# Загрузки клиентов лежат в wp-content/uploads и не затрагиваются.
set -euo pipefail

TARGET="$1"; WP_PATH="$2"; DOMAIN="$3"; OTHER="$4"; DRY="$5"; SHA="$6"
BASE="$HOME/.podval-deploy"
PAYLOAD="$BASE/payload-$SHA.tgz"

say() { printf '%s\n' "$*"; }
# Строки вывода в массив без process substitution: на хостинге нет /dev/fd.
to_array() { # to_array <имя_массива> <текст>
  local -n _arr="$1"; _arr=()
  local line
  while IFS= read -r line; do
    if [[ -n "$line" ]]; then _arr+=("$line"); fi
  done <<< "$2"
}
die() { printf '::error::%s\n' "$*"; exit 1; }

[[ -f "$PAYLOAD" ]] || die "Нет архива $PAYLOAD"

# --- 1. Корень WordPress ----------------------------------------------------
if [[ -n "$WP_PATH" ]]; then
  [[ "$WP_PATH" = /* ]] || WP_PATH="$HOME/$WP_PATH"
else
  to_array all "$(find "$HOME" -maxdepth 5 -name wp-config.php -not -path "$BASE/*" \
                    -printf '%h\n' 2>/dev/null | sort -u || true)"
  roots=()
  for d in "${all[@]}"; do
    if [[ -d "$d/wp-content" ]]; then roots+=("$d"); fi
  done
  say "Найдено установок WordPress: ${#roots[@]}"
  for d in "${roots[@]}"; do say "  - $d"; done

  # Сначала — папки, в пути которых есть домен этого сайта (и нет домена второго).
  pick=()
  for d in "${roots[@]}"; do
    [[ "$d" == *"$DOMAIN"* ]] || continue
    [[ -n "$OTHER" && "$OTHER" == *"$DOMAIN"* && "$d" == *"$OTHER"* ]] && continue
    pick+=("$d")
  done
  [[ ${#pick[@]} -eq 1 ]] || die "Не удалось однозначно найти сайт $DOMAIN (кандидатов: ${#pick[@]}). Задайте путь переменной репозитория $( [[ $TARGET == prod ]] && echo PROD_WP_PATH || echo DEV_WP_PATH )."
  WP_PATH="${pick[0]}"
fi

WPC="$WP_PATH/wp-content"
[[ -d "$WPC/themes" && -d "$WPC/plugins" ]] || die "В $WP_PATH нет wp-content/themes и wp-content/plugins — это не корень WordPress."
say "Сайт: $DOMAIN → $WP_PATH"

# --- 2. Распаковка ------------------------------------------------------------
REL="$BASE/release-$TARGET-$SHA"
rm -rf "$REL" && mkdir -p "$REL"
tar -xzf "$PAYLOAD" -C "$REL"

to_array parts "$(cd "$REL" && find themes plugins -mindepth 1 -maxdepth 1 -type d | sort)"
[[ ${#parts[@]} -gt 0 ]] || die "Архив пуст"

# Статичные чек-листы (только dev): папка <корень сайта>/check-list, WordPress её не касается.
STATIC=""
if [[ -d "$REL/check-list" ]]; then STATIC="check-list"; fi

if [[ "$DRY" == 1 ]]; then
  say "Пробный прогон, ничего не меняю. Было бы заменено:"
  for p in "${parts[@]}"; do
    if [[ -e "$WPC/$p" ]]; then say "  ~ wp-content/$p"; else say "  + wp-content/$p"; fi
  done
  if [[ -n "$STATIC" ]]; then
    if [[ -e "$WP_PATH/$STATIC" ]]; then say "  ~ $STATIC/"; else say "  + $STATIC/"; fi
  fi
  rm -rf "$REL" "$PAYLOAD"
  exit 0
fi

# --- 3. Замена папок с резервной копией ---------------------------------------
BAK="$BASE/backup-$TARGET"
rm -rf "$BAK" && mkdir -p "$BAK/themes" "$BAK/plugins"
for p in "${parts[@]}"; do
  if [[ -e "$WPC/$p" ]]; then
    mv "$WPC/$p" "$BAK/$p"
    say "  ~ wp-content/$p"
  else
    say "  + wp-content/$p"
  fi
  mv "$REL/$p" "$WPC/$p"
done

if [[ -n "$STATIC" ]]; then
  if [[ -e "$WP_PATH/$STATIC" ]]; then
    mv "$WP_PATH/$STATIC" "$BAK/$STATIC"
    say "  ~ $STATIC/"
  else
    say "  + $STATIC/"
  fi
  mv "$REL/$STATIC" "$WP_PATH/$STATIC"
  chmod -R u=rwX,go=rX "$WP_PATH/$STATIC"
fi

printf '%s %s\n' "$SHA" "$(date -u +%FT%TZ)" > "$BASE/$TARGET.last"
rm -rf "$REL" "$PAYLOAD"
# Старые архивы от прерванных запусков
find "$BASE" -maxdepth 1 -name 'payload-*.tgz' -mtime +2 -delete 2>/dev/null || true
say "Готово: $SHA. Прежняя версия — в $BAK"
