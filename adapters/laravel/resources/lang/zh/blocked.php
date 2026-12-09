<?php

// Halaman blokir Waffle. Timpa per aplikasi di lang/vendor/waffle/zh/blocked.php.
return [
    'block' => ['title' => '请求已被拦截', 'lead' => '本站的安全防护在处理之前拦截了您的请求。', 'chip' => '已拦截'],
    'ban' => ['title' => '访问暂时受限', 'lead' => '由于反复出现可疑活动，您的 IP 地址已被暂时限制。', 'chip' => 'IP 受限'],
    'rate' => ['title' => '请求过于频繁', 'lead' => '您发送请求的速度过快，请稍候再试。', 'chip' => '已限流'],
    'incident' => '事件编号',
    'time' => '时间',
    'status' => '状态',
    'ip' => '您的 IP',
    'retry' => '重试',
    'home' => '返回首页',
    'copy' => '复制详情',
    'copied' => '已复制',
    'wait' => ':seconds 秒后可重试',
    'ready' => '现在可以重试了。',
    'help_incident' => '如有误判，请将事件编号发送给网站管理员。',
    'help' => '如有误判，请联系网站管理员。',
    'protected' => '由 Waffle 提供防护',
];
