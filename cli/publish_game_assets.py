#!/usr/bin/env python3
"""Schneidet fehlende Item-Icons aus den geladenen Bundles und öffnet einen PR.

Siehe install/GAME_ASSETS_CHECK.md. Es werden nur neue Dateien angelegt,
bestehende nie überschrieben. Der Merge bleibt manuell.

Aufruf: publish_game_assets.py <staging-ordner> [--dry-run]
"""
import json
import os
import re
import subprocess
import sys
import urllib.request
from base64 import b64encode

import UnityPy

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
WORK = os.environ.get('ASSETS_WORK_DIR', os.path.join(ROOT, 'storage/game_assets/repo'))
BASE = os.environ.get('ASSETS_BASE_REF', 'origin/main')
CONFIG = '/etc/sfguilds/assets-token'
REPO_URL = 'https://git.uliana.de/DasAoD/sfguildsv2.git'
API_URL = 'https://git.uliana.de/api/v1/repos/DasAoD/sfguildsv2/pulls'
ITEMS = 'public/assets/images/items'
SAFE_NAME = re.compile(r'[A-Za-z0-9_]+')


def read_token():
    try:
        with open(CONFIG, encoding='ascii') as f:
            return f.read().strip()
    except FileNotFoundError:
        return ''


def git(*args, token=''):
    env = dict(os.environ, HOME=os.path.dirname(WORK), GIT_TERMINAL_PROMPT='0')
    if token:
        # Token nur über die Umgebung, damit er nicht in der Prozessliste oder .git/config steht
        auth = b64encode(f'token:{token}'.encode()).decode()
        env.update(GIT_CONFIG_COUNT='1', GIT_CONFIG_KEY_0='http.extraHeader',
                   GIT_CONFIG_VALUE_0=f'Authorization: Basic {auth}')
    result = subprocess.run(['git', '-C', WORK, *args], env=env, capture_output=True, text=True, timeout=300)
    if result.returncode != 0:
        raise RuntimeError(f'git {args[0]} fehlgeschlagen: {result.stderr.strip()[-300:]}')
    return result.stdout.strip()


def prepare_clone():
    if not os.path.isdir(os.path.join(WORK, '.git')):
        os.makedirs(WORK, exist_ok=True)
        git('clone', '-q', REPO_URL, '.')
    git('fetch', '-q', '--prune', 'origin')
    git('checkout', '-q', '-f', '--detach', BASE)
    git('clean', '-q', '-fd')


def cut_missing(staging):
    items = os.path.join(WORK, ITEMS)
    added = []
    for bundle in sorted(os.listdir(staging)):
        if not SAFE_NAME.fullmatch(bundle):
            continue
        target = os.path.join(items, bundle)
        if not os.path.isdir(target):
            raise RuntimeError(f'Unbekanntes Bundle ohne Zielordner: {bundle}')
        have = {name.lower() for name in os.listdir(target)}
        for obj in UnityPy.load(os.path.join(staging, bundle)).objects:
            if obj.type.name != 'Sprite':
                continue
            sprite = obj.read()
            filename = f'{sprite.m_Name}.png'
            # Namen kommen aus fremden Daten und dürfen keine Pfade enthalten
            if not SAFE_NAME.fullmatch(sprite.m_Name) or filename.lower() in have:
                continue
            sprite.image.save(os.path.join(target, filename))
            have.add(filename.lower())
            added.append(f'{bundle}/{filename}')
    return added


def open_pr(asset_path, added, token):
    branch = f'feature/item-icons-{asset_path}'
    if git('ls-remote', '--heads', 'origin', branch, token=token):
        return f'Branch {branch} existiert bereits, nichts gepusht.'
    git('checkout', '-q', '-b', f'tmp-{os.getpid()}')
    git('add', '--', *[f'{ITEMS}/{name}' for name in added])
    names = ', '.join(added) if len(added) <= 3 else f'items ({len(added)} files)'
    message = (f'{names}: add missing item icons\n\n'
               f'- Cut with UnityPy from {asset_path}\n'
               f'- Existing files unchanged\n\n'
               f'Co-authored-by: Claude <claude@anthropic.com>')
    git('-c', 'user.name=sfguilds asset bot', '-c', 'user.email=assets@sfguilds.de', 'commit', '-q', '-m', message)
    git('push', '-q', 'origin', f'HEAD:refs/heads/{branch}', token=token)
    payload = {
        'base': 'main',
        'head': branch,
        'title': f'Item-Icons aus {asset_path} ergänzen',
        'body': 'Automatisch erstellt, bitte vor dem Merge ansehen.\n\n' + '\n'.join(f'- `{n}`' for n in added),
    }
    request = urllib.request.Request(API_URL, data=json.dumps(payload).encode(), headers={
        'Authorization': f'token {token}', 'Content-Type': 'application/json'})
    with urllib.request.urlopen(request, timeout=30) as response:
        return 'PR: ' + json.load(response)['html_url']


def main():
    args = [a for a in sys.argv[1:] if a != '--dry-run']
    dry_run = '--dry-run' in sys.argv
    if len(args) != 1 or not os.path.isdir(args[0]):
        sys.exit('Aufruf: publish_game_assets.py <staging-ordner> [--dry-run]')
    staging = os.path.abspath(args[0])
    asset_path = os.path.basename(staging)
    if not re.fullmatch(r'sfprod[0-9]+\.[0-9]+\.[0-9]+', asset_path):
        sys.exit('Unerwarteter Staging-Ordner')

    prepare_clone()
    added = cut_missing(staging)
    if not added:
        print('Keine neuen Icons.')
        return
    print(f'{len(added)} neue Icons: ' + ', '.join(added[:10]) + (' …' if len(added) > 10 else ''))
    token = read_token()
    if dry_run:
        print('Testlauf, nichts gepusht.')
    elif not token:
        print(f'Kein Token in {CONFIG}, kein PR erstellt.')
    else:
        print(open_pr(asset_path, added, token))


if __name__ == '__main__':
    try:
        main()
    except Exception as e:  # der Aufrufer meldet den Text weiter
        sys.exit(f'Icons/PR fehlgeschlagen: {e}')
