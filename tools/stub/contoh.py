"""Cadangan contoh.py, dipakai tools/check_v3.py hanya bila contoh.py asli tidak ada di sebelah deteksi_luas_v3.py.

Isi: (1) 14 aturan _RULES dalam bentuk v3 asli (sebelum penulisan ulang di tools/rewrites.py); teksnya sama dengan
contoh.py asli setelah "\\\"" dibaca sebagai '"' (tools/check_parity.py membuktikannya); (2) norm() = salinan norm()
asli (tools/engine_norm.py). Fungsi classify() dan annotate() hanya kerangka: v3 tidak memakainya.
Dengan contoh.py asli di folder v3 stub ini tidak dipakai.
"""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from engine_norm import norm  # noqa: E402,F401

import re
_RULES = (("sqli", {'bool_num': re.compile('\\b(?:or|and)\\s+[\'"]?\\d+[\'"]?\\s*(?:=|<>|!=|<|>|like)\\s*[\'"]?\\d+'), 'bool_str': re.compile('\\b(?:or|and)\\s+([\'"])(\\w*)\\1\\s*=\\s*\\1\\2\\1?'), 'error': re.compile('\\b(?:extractvalue|updatexml)\\s*\\('), 'order_by': re.compile('[\'"]\\s*order\\s+by\\s+\\d+|^\\s*\\d+\\s+order\\s+by\\s+\\d+\\s*(?:--[\\s+-]*|#)?$'), 'quote_comment': re.compile('[\'"]\\s*(?:--[\\s+-]*$|#\\s*$)'), 'schema': re.compile('\\binformation_schema\\b|\\bsqlite_master\\b|\\bpg_catalog\\b|\\bsysobjects\\b'), 'stacked': re.compile(';\\s*(?:select\\s.+\\sfrom\\b|insert\\s+into\\b|update\\s+\\w+\\s+set\\b|delete\\s+from\\b|drop\\s+(?:table|database)\\b|exec(?:ute)?\\s)'), 'time': re.compile('\\b(?:sleep|pg_sleep|benchmark)\\s*\\(|\\bwaitfor\\s+delay\\b'), 'union': re.compile('\\bunion(?:\\s+(?:all|distinct))?\\s+select\\s+(?:null\\b|\\d|@@|\\w+\\s*\\(|[\\w.,\'"()*\\s]+?\\sfrom\\b)')}, {'paren_comment': re.compile('\\)\\s*(?:--[\\s+-]*$|#\\s*$)')}), ("cmdi", {'chain': re.compile('(?:;|\\|\\|?|&&|\\n|&(?!\\s))\\s*(?:cat|ls|id|whoami|uname|curl|wget|nc|ncat|bash|sh|ping|nslookup|echo|python\\d?|perl|php)\\b(?=\\s*$|\\s*[;|&)`\\n]|\\s+(?:-\\w|[/.~$\'"]|\\w+://|\\d{1,3}\\.\\d{1,3}\\.))'), 'files': re.compile('/etc/(?:passwd|shadow|hosts)\\b|/bin/(?:ba|da)?sh\\b|\\bcmd(?:\\.exe)?\\s*/c\\b|\\bpowershell(?:\\.exe)?\\s+-'), 'sleep': re.compile('(?:;|\\|\\|?|&&|\\n|&(?!\\s))\\s*sleep\\s+\\d+'), 'subst': re.compile('\\$\\(\\s*(?:cat|ls|id|whoami|uname|curl|wget|nc|ncat|bash|sh|ping|nslookup|echo|python\\d?|perl|php)\\b(?=\\s*$|\\s*[;|&)`\\n]|\\s+(?:-\\w|[/.~$\'"]|\\w+://|\\d{1,3}\\.\\d{1,3}\\.))|`\\s*(?:cat|ls|id|whoami|uname|curl|wget|nc|ncat|bash|sh|ping|nslookup|echo|python\\d?|perl|php)\\b(?=\\s*$|\\s*[;|&)`\\n]|\\s+(?:-\\w|[/.~$\'"]|\\w+://|\\d{1,3}\\.\\d{1,3}\\.))')}, {}))
def classify(v): return (None, [])
def annotate(df): return df
