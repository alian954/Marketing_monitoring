<?php

/*
 * Permission groups an organization owner can grant to an editor member. A member whose permissions were
 * never customized keeps every group. Routes are matched by name; reads stay open unless the group
 * restricts viewing.
 */
return [
    'monitoring' => [
        'label' => '網站監測',
        'description' => '新增或修改監測項目、處理事件、維護時段、狀態頁與通知。',
        'routes' => ['monitors.*', 'incidents.*', 'status-pages.*', 'notifications.*'],
        'restricts_viewing' => false,
    ],
    'clients' => [
        'label' => '客戶與行銷資料',
        'description' => '維護客戶、活動、預算、幣別、行銷日曆、警示規則、關鍵字、競品、名單與營收資料。',
        'routes' => [
            'clients.store', 'clients.update', 'clients.destroy',
            'clients.budgets.*', 'clients.currencies.*', 'clients.exchange-rates.*', 'clients.annotations.*',
            'clients.marketing-alerts.*', 'clients.keywords.*', 'clients.competitors.*', 'clients.ad-campaigns.*',
            'clients.ad-imports.*', 'clients.leads.*', 'clients.store-revenue.*', 'clients.ad-changes.*',
            'social-engagement-targets.*',
        ],
        'restricts_viewing' => false,
    ],
    'reports' => [
        'label' => '報表與 AI 分析',
        'description' => '建立報表分享、排程、範本與 AI 行銷洞察、AI 問答。',
        'routes' => ['clients.report-shares.*', 'clients.report-schedules.*', 'clients.report-templates.*', 'clients.report-snapshots.*', 'clients.insights.*', 'clients.ai-questions.*', 'ai.portfolio-analysis.*'],
        'restricts_viewing' => false,
    ],
    'tasks' => [
        'label' => '工作任務',
        'description' => '建立、指派、更新與刪除工作任務。',
        'routes' => ['tasks.*'],
        'restricts_viewing' => false,
    ],
    'client_portal' => [
        'label' => '素材審核與客戶專區',
        'description' => '送出素材審核、邀請或停用客戶專區聯絡人。',
        'routes' => ['approvals.*', 'clients.portal.*'],
        'restricts_viewing' => false,
    ],
    'contracts' => [
        'label' => '合約與財務',
        'description' => '查看與維護客戶合約、月費、服務費與投資報酬（含行銷成本）。沒有此權限的成員也看不到這些頁面。',
        'routes' => ['contracts.*', 'clients.roi.*'],
        'restricts_viewing' => true,
    ],
];
