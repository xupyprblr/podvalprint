#!/usr/bin/env python3
"""Сборка закрытых паролем чек-листов для dev.podvalny.by/check-list/.

Исходники (Markdown с front matter) в репозиторий не кладутся: в нём только
зашифрованный результат. Каждая страница шифруется AES-256-GCM, ключ выводится
из пароля через PBKDF2-SHA256; расшифровка идёт в браузере (WebCrypto),
сервер видит только шифротекст.

    pip install markdown cryptography
    CHECKLISTS_PASSWORD='…' python3 checklists/build.py <папка с .md> checklists/site

Front matter файла:  title (обязательно), updated (ГГГГ-ММ-ДД), status (необязательно).
Имя файла без .md становится адресом страницы: 01-ooo-dtf.md → 01-ooo-dtf.html.
"""
import base64
import hashlib
import html
import json
import os
import re
import secrets
import sys
from pathlib import Path

import markdown
from cryptography.hazmat.primitives import hashes
from cryptography.hazmat.primitives.ciphers.aead import AESGCM
from cryptography.hazmat.primitives.kdf.pbkdf2 import PBKDF2HMAC

ITERATIONS = 600_000
TEMPLATE = Path(__file__).with_name("template.html")
STATE = Path(__file__).with_name("state.php")


def b64(data: bytes) -> str:
    return base64.b64encode(data).decode()


def parse(path: Path) -> tuple[dict, str]:
    text = path.read_text(encoding="utf-8")
    meta: dict = {}
    m = re.match(r"^---\n(.*?)\n---\n", text, re.S)
    if m:
        for line in m.group(1).splitlines():
            if ":" in line:
                k, v = line.split(":", 1)
                meta[k.strip()] = v.strip().strip('"')
        text = text[m.end():]
    if "title" not in meta:
        sys.exit(f"{path.name}: нет title во front matter")
    return meta, text


def tasks(body: str, page_id: str) -> tuple[str, list[str]]:
    """«[ ] текст» → чекбокс. Ключ отметки — хэш текста пункта, чтобы отметки
    читателя не съезжали, когда в документ добавляют или убирают пункты."""
    keys: list[str] = []

    def repl(m: re.Match) -> str:
        p, mark = m.group(1) or "", m.group(2)
        text = re.sub(r"<[^>]+>", "", m.group(3))
        k = hashlib.sha1(text.strip().encode("utf-8")).hexdigest()[:10]
        keys.append(k)
        checked = " checked" if mark.lower() == "x" else ""
        return f'<li class="task">{p}<input type="checkbox" data-k="{page_id}:{k}"{checked}> {m.group(3)}'

    return re.sub(r"<li>(<p>)?\[([ xX])\] ([^\n]*)", repl, body), keys


def encrypt(key: bytes, plaintext: str) -> dict:
    iv = secrets.token_bytes(12)
    ct = AESGCM(key).encrypt(iv, plaintext.encode("utf-8"), None)
    return {"iv": b64(iv), "ct": b64(ct)}


def page(title: str, salt: bytes, payload: dict, back: bool) -> str:
    data = {"salt": b64(salt), "iter": ITERATIONS, **payload}
    return (TEMPLATE.read_text(encoding="utf-8")
            .replace("{{TITLE}}", html.escape(title))
            .replace("{{BACK}}", '<a class="back" href="./">← Все чек-листы</a>' if back else "")
            .replace("{{DATA}}", json.dumps(data)))


def main() -> None:
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    src, out = Path(sys.argv[1]), Path(sys.argv[2])
    password = os.environ.get("CHECKLISTS_PASSWORD", "")
    if len(password) < 12:
        sys.exit("Задайте CHECKLISTS_PASSWORD (не короче 12 символов)")

    salt = secrets.token_bytes(16)
    # 64 байта: первые 32 — ключ AES, вторые 32 — токен доступа к общим отметкам (state.php).
    bits = PBKDF2HMAC(algorithm=hashes.SHA256(), length=64, salt=salt,
                      iterations=ITERATIONS).derive(password.encode("utf-8"))
    key, token = bits[:32], bits[32:].hex()

    out.mkdir(parents=True, exist_ok=True)
    for old in [*out.glob("*.html"), *out.glob("*.php")]:
        old.unlink()

    items = []
    for path in sorted(src.glob("*.md")):
        meta, text = parse(path)
        slug = path.stem
        if not re.fullmatch(r"[a-z0-9-]+", slug):
            sys.exit(f"{path.name}: имя файла — только латиница, цифры и дефис")
        body = markdown.markdown(text, extensions=["tables", "sane_lists"], output_format="html")
        body, keys = tasks(body, slug)
        total = len(keys)
        info = " · ".join(x for x in (f"обновлено {meta['updated']}" if meta.get("updated") else "",
                                       meta.get("status", "")) if x)
        inner = (f'<p class="meta">{html.escape(info)}</p>' if info else "") + body
        (out / f"{slug}.html").write_text(
            page("Документ", salt, encrypt(key, inner), back=True), encoding="utf-8")
        items.append((slug, meta, keys))
        print(f"  {slug}.html  ({total} пунктов)")

    lis = "".join(
        f'<li><a href="{s}.html">{html.escape(m["title"])}</a>'
        f'<span class="meta">{html.escape(" · ".join(x for x in (m.get("status", ""), "обновлено " + m["updated"] if m.get("updated") else "") if x))}'
        f'</span><span class="progress" data-page="{s}" data-keys="{",".join(t)}"></span></li>'
        for s, m, t in items)
    index = ('<h1>Подвальный Принт: чек-листы запуска</h1>'
             '<p>Отметки в чек-листах общие для всех, у кого есть пароль.</p>'
             f'<ul class="index">{lis}</ul>')
    (out / "index.html").write_text(page("Документы", salt, encrypt(key, index), back=False),
                                    encoding="utf-8")

    (out / ".htaccess").write_text(
        "# Служебная папка: не индексировать, не кэшировать, не показывать список файлов\n"
        "Options -Indexes\n"
        "DirectoryIndex index.html\n"
        "<IfModule mod_headers.c>\n"
        '  Header set X-Robots-Tag "noindex, nofollow, noarchive"\n'
        '  Header set Cache-Control "no-store"\n'
        '  Header set Referrer-Policy "no-referrer"\n'
        "</IfModule>\n", encoding="utf-8")
    (out / "state.php").write_text(
        STATE.read_text(encoding="utf-8").replace(
            "{{AUTH_HASH}}", hashlib.sha256(token.encode()).hexdigest()), encoding="utf-8")
    (out / "robots.txt").write_text("User-agent: *\nDisallow: /\n", encoding="utf-8")
    print(f"Готово: {out}/ — {len(items)} документов")


if __name__ == "__main__":
    main()
