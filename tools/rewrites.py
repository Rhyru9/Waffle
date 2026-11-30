r"""Pola v3 yang diganti dengan padanan setara yang linear.

Masalah: `(?:...|\n|...)\s*Y` (aturan cmdi di v3) backtrack kuadratik pada baris baru berulang:
tiap `\n` dalam rentetan whitespace menjadi titik awal yang memindai sisa rentetan. Padanan: bila Y
diawali karakter non-spasi, Y hanya bisa cocok di ujung rentetan whitespace, jadi cukup mulai dari
baris baru TERAKHIR dalam rentetan itu: `\n\s*Y` == `\n[^\S\n]*Y`. Untuk gql_op,
`\w+[\w...]*` == `\w[\w...]*` karena kelas karakternya memuat \w. Hanya `[^\S\n]*` yang dipakai di
dalam grup, jadi tidak perlu lookahead atau lookbehind.

Aturan crlf: v3 sudah membatasinya (`\s{0,40}`), jadi paket lama yang mengekspor `\s*` tanpa batas
(kubik, 4.000 baris baru = 20 detik di V8) adalah selisih antara paket dan v3, bukan pola v3. Hanya
`crlf.crlf_split` masih ada di sini: `\n\s{0,40}\n\s{0,40}Y` mencoba 40 x 40 pembagian di tiap `\n`
(5 mikrodetik per baris baru di V8). Karena Y diawali karakter bukan-spasi, dua `\n` terakhir sebelum
Y selalu bisa dipakai, dan di antara serta sesudah keduanya hanya ada spasi bukan-`\n` (paling banyak 40,
sebab keduanya terletak di dalam rentang 40 spasi aslinya): `\n[^\S\n]{0,40}\n[^\S\n]{0,40}Y`.

Keluarga kedua, fuzz.overflow: `(.)\1{255,}` == `(.)\1{255}` untuk search()/test() (sisa pengulangan
tidak mempengaruhi ada-tidaknya kecocokan). Bentuk `{255,}` membuat JIT PCRE di PHP kehabisan stack pada
~65.000 karakter yang sama berturut-turut, preg_match mengembalikan false, dan mesin PHP lama
menganggapnya "tidak cocok": string overflow yang makin panjang justru lolos dari aturan overflow.

Keluarga ketiga, spasi yang bisa dibagi dua cara: `\s*\(*\s*` dan `\s*['"]?\s*` (cmp_generic,
cmp_str, rlike_select, css_expr). Dengan n spasi lalu kegagalan, pembagian n = a + c dicoba satu per
satu: kuadratik. Bahasanya sama dengan `\s*(?:\(+\s*)?` (tanpa "(" hanya satu rentetan spasi, dengan "("
spasi - "(" - spasi), yang linear. Di `union ... select`, `\s+` lalu `[\w...\s]+?\sfrom` (kelas itu memuat
\s) sama dengan `\s[\w...\s]+?\sfrom`: karakter pertama spasi, terakhir spasi, panjang >= 3, semuanya
anggota kelas. Dua alternatif awal (null, \d, @@, \w+\s*\() hanya bisa mulai di karakter bukan-spasi
pertama, jadi tetap di bawah `\s+`. Yang tersisa kuadratik di pola ini hanyalah banyak "union select"
berturut-turut tanpa "from" (tiap awal memindai sisa teks), sama seperti di v3.

export_rules.py menolak mengekspor jika pola v3 berubah dari `source`. check_rewrites.py membuktikan
kesetaraan (string kecil lengkap + 150.000 string acak per aturan) dan dijalankan oleh
engines/js/test/rewrites.test.js. Tiap entri: id -> (source, replacement).
"""

REWRITES = {
    'cmdi.chain': (
        r'''(?:;|\|\|?|&&|\n|&(?!\s))\s*(?:cat|ls|id|whoami|uname|curl|wget|nc|ncat|bash|sh|ping|nslookup|echo|python\d?|perl|php)\b(?=\s*$|\s*[;|&)`\n]|\s+(?:-\w|[/.~$'"]|\w+://|\d{1,3}\.\d{1,3}\.))''',
        r'''(?:(?:;|\|\|?|&&|&(?!\s))\s*|\n[^\S\n]*)(?:cat|ls|id|whoami|uname|curl|wget|nc|ncat|bash|sh|ping|nslookup|echo|python\d?|perl|php)\b(?=\s*$|\s*[;|&)`\n]|\s+(?:-\w|[/.~$'"]|\w+://|\d{1,3}\.\d{1,3}\.))''',
    ),
    'cmdi.sleep': (
        r'''(?:;|\|\|?|&&|\n|&(?!\s))\s*sleep\s+\d+''',
        r'''(?:(?:;|\|\|?|&&|&(?!\s))\s*|\n[^\S\n]*)sleep\s+\d+''',
    ),
    'cmdi.chain2': (
        r'''(?:;|\|\|?|&&|\n|&)\s*(?:cat|ls|id|whoami|uname|curl|wget|nc|ncat|bash|sh|ping|nslookup|echo|python\d?|perl|php|dir|ipconfig|ifconfig|netstat|hostname|ps|kill|chmod|rm|tftp|certutil|systeminfo|tasklist|printenv)\b(?=\s*$|\s*[;|&)`\n]|\s+(?:-\w|[/.~$'"]|\w+://|\d{1,3}\.\d{1,3}\.|[a-z]:[\\/]))''',
        r'''(?:(?:;|\|\|?|&&|&)\s*|\n[^\S\n]*)(?:cat|ls|id|whoami|uname|curl|wget|nc|ncat|bash|sh|ping|nslookup|echo|python\d?|perl|php|dir|ipconfig|ifconfig|netstat|hostname|ps|kill|chmod|rm|tftp|certutil|systeminfo|tasklist|printenv)\b(?=\s*$|\s*[;|&)`\n]|\s+(?:-\w|[/.~$'"]|\w+://|\d{1,3}\.\d{1,3}\.|[a-z]:[\\/]))''',
    ),
    'cmdi.sleep_cmd': (
        r'''(?:[;|&`\n]|\bsh\s+-c\s+['"])\s*(?:/bin/)?(?:sleep|timeout)\s+\d+''',
        r'''(?:(?:[;|&`]|\bsh\s+-c\s+['"])\s*|\n[^\S\n]*)(?:/bin/)?(?:sleep|timeout)\s+\d+''',
    ),
    'cmdi.bare_win': (
        r'''(?:^|[;|&`\n]|\$\()\s*(?:ipconfig\s*/\w+|netsh\s+\w+|net\s+(?:user|view|share|localgroup|use|start|stop)\b|systeminfo\b|tasklist\b|reg\s+(?:add|query|delete)\s+"?hk|wmic\s+\w+|certutil\s+-\w+|bitsadmin\s+/\w+|schtasks\s+/\w+|vssadmin\s+delete)''',
        r'''(?:(?:^|[;|&`]|\$\()\s*|\n[^\S\n]*)(?:ipconfig\s*/\w+|netsh\s+\w+|net\s+(?:user|view|share|localgroup|use|start|stop)\b|systeminfo\b|tasklist\b|reg\s+(?:add|query|delete)\s+"?hk|wmic\s+\w+|certutil\s+-\w+|bitsadmin\s+/\w+|schtasks\s+/\w+|vssadmin\s+delete)''',
    ),
    'cmdi.bare_unix': (
        r'''(?:^|[;|&`\n]|\$\()\s*(?:which\s+(?:nc|ncat|netcat|python\d?|perl|php|gcc|wget|curl|bash)\b|cat\s+/(?:etc|proc|var|root|home)|uname\s+-[a-z]+|ifconfig\b|netstat\s+-[a-z]+)''',
        r'''(?:(?:^|[;|&`]|\$\()\s*|\n[^\S\n]*)(?:which\s+(?:nc|ncat|netcat|python\d?|perl|php|gcc|wget|curl|bash)\b|cat\s+/(?:etc|proc|var|root|home)|uname\s+-[a-z]+|ifconfig\b|netstat\s+-[a-z]+)''',
    ),
    'cmdi.bare_ls': (
        r'''(?:^|[;|&`\n]|\$\()\s*ls\s+-[a-z]+''',
        r'''(?:(?:^|[;|&`]|\$\()\s*|\n[^\S\n]*)ls\s+-[a-z]+''',
    ),
    'sqli.union': (
        r'''\bunion(?:\s+(?:all|distinct))?\s+select\s+(?:null\b|\d|@@|\w+\s*\(|[\w.,'"()*\s]+?\sfrom\b)''',
        r'''\bunion(?:\s+(?:all|distinct))?\s+select(?:\s+(?:null\b|\d|@@|\w+\s*\()|\s[\w.,'"()*\s]+?\sfrom\b)''',
    ),
    'sqli.cmp_generic': (
        r'''\b(?:and|or)\s*\(*\s*\d+\s*(?:=|<>|!=|<=|>=|<|>|like|rlike|regexp)\s*\(*\s*(?:\d|select\b|['"(]|\w+\s*\()''',
        r'''\b(?:and|or)\s*(?:\(+\s*)?\d+\s*(?:=|<>|!=|<=|>=|<|>|like|rlike|regexp)\s*(?:\(+\s*)?(?:\d|select\b|['"(]|\w+\s*\()''',
    ),
    'sqli.cmp_str': (
        r'''\b(?:and|or)\s*\(*\s*(['"])\w*\1\s*(?:=|like|rlike|regexp)\s*\(*\s*['"]''',
        r'''\b(?:and|or)\s*(?:\(+\s*)?(['"])\w*\1\s*(?:=|like|rlike|regexp)\s*(?:\(+\s*)?['"]''',
    ),
    'sqli.rlike_select': (
        r'''\b(?:rlike|regexp)\s*\(?\s*select\b''',
        r'''\b(?:rlike|regexp)\s*(?:\(\s*)?select\b''',
    ),
    'xss.css_expr': (
        r'''\b(?:expression|behavior)\s*\(|url\s*\(\s*['"]?\s*javascript''',
        r'''\b(?:expression|behavior)\s*\(|url\s*\(\s*(?:['"]\s*)?javascript''',
    ),
    'crlf.crlf_split': (
        r'''\n\s{0,40}\n\s{0,40}(?:<|http/\d)|\nhttp/\d\.\d\s{0,40}\d{3}''',
        r'''\n[^\S\n]{0,40}\n[^\S\n]{0,40}(?:<|http/\d)|\nhttp/\d\.\d\s{0,40}\d{3}''',
    ),
    'fuzz.overflow': (
        r'''(.)\1{255,}''',
        r'''(.)\1{255}''',
    ),
    'graphql.gql_op': (
        r'''^\s*(?:query|mutation|subscription)\b[^{]{0,60}\{|^\s*\{\s*\w+[\w\s(),:"$!]*\{''',
        r'''^\s*(?:query|mutation|subscription)\b[^{]{0,60}\{|^\s*\{\s*\w[\w\s(),:"$!]*\{''',
    ),
}


def apply(rule_id: str, pattern: str) -> str:
    """Pola yang dipakai paket: padanan jika ada, tetapi hanya jika pola v3 belum berubah."""
    if rule_id not in REWRITES:
        return pattern
    source, replacement = REWRITES[rule_id]
    if pattern != source:
        raise ValueError(f"{rule_id}: pola v3 berubah, tinjau tools/rewrites.py")
    return replacement


if __name__ == "__main__":
    import json

    print(json.dumps(REWRITES, ensure_ascii=False))
