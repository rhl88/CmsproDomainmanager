<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>域名查询 — 子域名可用性查询与 Whois 信息</title>
    <meta name="description" content="查询子域名可用性，获取 Whois 注册信息，快速了解域名状态。">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ url()->current() }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/layui/css/layui.css') }}">
    <style>
        :root {
            --primary: #1e40af;
            --primary-light: #3b82f6;
            --primary-dark: #1e3a8a;
            --bg: #ffffff;
            --bg-gray: #f8fafc;
            --text: #1e293b;
            --text-light: #64748b;
            --text-muted: #94a3b8;
            --border: #e2e8f0;
            --radius: 8px;
            --max-width: 960px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", sans-serif;
            background: var(--bg-gray);
            color: var(--text);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* 页面头部 */
        .page-header {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 50%, var(--primary-light) 100%);
            color: #fff;
            padding: 48px 24px 36px;
            text-align: center;
        }

        .page-header h1 { font-size: 28px; font-weight: 700; margin-bottom: 8px; }
        .page-header p { font-size: 15px; opacity: 0.85; }

        /* 主容器 */
        .main-container {
            max-width: var(--max-width);
            margin: 0 auto;
            padding: 0 16px;
        }

        /* 查询区域卡片 */
        .query-section {
            margin-top: -20px;
            position: relative;
            z-index: 2;
        }

        .query-card {
            background: var(--bg);
            border-radius: var(--radius);
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            overflow: hidden;
        }

        .query-tabs {
            display: flex;
            border-bottom: 1px solid var(--border);
        }

        .query-tab {
            flex: 1;
            padding: 14px 16px;
            text-align: center;
            font-size: 14px;
            font-weight: 500;
            color: var(--text-light);
            cursor: pointer;
            transition: all 0.2s;
            border-bottom: 2px solid transparent;
            background: none;
            border-top: none;
            border-left: none;
            border-right: none;
            font-family: inherit;
        }

        .query-tab:hover {
            color: var(--primary);
            background: rgba(30, 64, 175, 0.03);
        }

        .query-tab.active {
            color: var(--primary);
            border-bottom-color: var(--primary);
        }

        .query-body { padding: 20px; }

        .query-form {
            display: flex;
            gap: 12px;
        }

        .query-form .layui-input {
            flex: 1;
            height: 44px;
            line-height: 44px;
            font-size: 15px;
            border-radius: var(--radius);
            border-color: var(--border);
            padding: 0 14px;
        }

        .query-form .layui-input:focus {
            border-color: var(--primary-light) !important;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .query-form .layui-btn {
            height: 44px;
            line-height: 44px;
            padding: 0 28px;
            font-size: 15px;
            border-radius: var(--radius);
            flex-shrink: 0;
        }

        .query-hint {
            margin-top: 10px;
            font-size: 13px;
            color: var(--text-muted);
        }

        .query-hint span {
            display: inline-block;
            background: var(--bg-gray);
            padding: 1px 8px;
            border-radius: 3px;
            font-family: "SFMono-Regular", Consolas, monospace;
            font-size: 12px;
            color: var(--text-light);
            cursor: pointer;
            transition: all 0.15s;
            margin: 2px 3px;
        }

        .query-hint span:hover {
            background: rgba(30, 64, 175, 0.08);
            color: var(--primary);
        }

        /* 正在加载 */
        .loading-indicator {
            display: none;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 40px 0;
            color: var(--text-light);
            font-size: 14px;
        }

        .loading-indicator.show { display: flex; }
        .loading-indicator .layui-anim { font-size: 28px; }

        /* 结果区域 */
        .result-section {
            display: none;
            margin-top: 20px;
        }

        .result-section.show { display: block; }

        .result-card {
            background: var(--bg);
            border-radius: var(--radius);
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            padding: 24px;
            margin-bottom: 16px;
        }

        .result-card:last-child { margin-bottom: 0; }

        .result-card-title {
            font-size: 15px;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* ===== 单行列表样式 ===== */
        .domain-list {
            list-style: none;
            padding: 0;
        }

        .domain-list-item {
            display: flex;
            align-items: center;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
            transition: background 0.15s;
        }

        .domain-list-item:last-child { border-bottom: none; }
        .domain-list-item:hover { background: var(--bg-gray); }

        .domain-list-item .status-icon {
            font-size: 18px;
            margin-right: 10px;
            flex-shrink: 0;
        }

        .domain-list-item .domain-name {
            font-size: 15px;
            font-weight: 600;
            color: var(--text);
            font-family: "SFMono-Regular", Consolas, monospace;
            flex: 1;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .domain-list-item .price-tag {
            font-size: 13px;
            color: var(--text-light);
            margin: 0 16px;
            flex-shrink: 0;
        }

        .domain-list-item .price-tag .free { color: #16a34a; font-weight: 600; }
        .domain-list-item .price-tag .paid { color: #a16207; font-weight: 600; }

        .domain-list-item .apply-btn {
            display: inline-block;
            padding: 6px 20px;
            border-radius: 20px;
            font-size: 13px;
            background: var(--primary);
            color: #fff;
            text-decoration: none;
            transition: background 0.15s;
            flex-shrink: 0;
            border: none;
            cursor: pointer;
        }

        .domain-list-item .apply-btn:hover { background: var(--primary-dark); }

        .domain-list-item .apply-btn.disabled {
            background: var(--text-muted);
            cursor: not-allowed;
        }

        /* 推荐区域 */
        .recommend-section {
            display: none;
            margin-top: 20px;
        }

        .recommend-section.show { display: block; }

        .recommend-card {
            background: var(--bg);
            border-radius: var(--radius);
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            padding: 24px;
        }

        .recommend-card .recommend-title {
            font-size: 15px;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .recommend-more {
            text-align: center;
            margin-top: 16px;
        }

        .recommend-more .load-more-btn {
            display: inline-block;
            padding: 8px 32px;
            border: 1px solid var(--border);
            border-radius: 20px;
            font-size: 14px;
            color: var(--text-light);
            background: var(--bg);
            cursor: pointer;
            transition: all 0.15s;
            font-family: inherit;
        }

        .recommend-more .load-more-btn:hover {
            border-color: var(--primary-light);
            color: var(--primary);
        }

        .recommend-more .load-more-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* 不可申请提示 */
        .unavailable-box {
            text-align: center;
            padding: 30px 0;
        }

        .unavailable-box .status-icon { font-size: 48px; margin-bottom: 12px; }

        .unavailable-box .status-text {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 6px;
        }

        .unavailable-box .status-text.fail { color: #dc2626; }
        .unavailable-box .status-detail {
            font-size: 14px;
            color: var(--text-light);
        }

        /* Whois 结果 */
        .whois-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .whois-item {
            padding: 10px 14px;
            background: var(--bg-gray);
            border-radius: 6px;
        }

        .whois-item .label {
            font-size: 12px;
            color: var(--text-muted);
            margin-bottom: 2px;
        }

        .whois-item .value {
            font-size: 14px;
            color: var(--text);
            font-weight: 500;
        }

        .whois-item.full-width { grid-column: 1 / -1; }

        /* DNS 记录表格 */
        .dns-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        .dns-table th {
            background: var(--bg-gray);
            padding: 10px 12px;
            text-align: left;
            font-weight: 600;
            color: var(--text-light);
            border-bottom: 1px solid var(--border);
        }

        .dns-table td {
            padding: 10px 12px;
            border-bottom: 1px solid var(--border);
            font-family: "SFMono-Regular", Consolas, monospace;
            font-size: 12px;
            word-break: break-all;
        }

        .dns-table tr:last-child td { border-bottom: none; }

        .dns-table .record-type {
            display: inline-block;
            padding: 1px 8px;
            border-radius: 3px;
            font-weight: 600;
            font-size: 11px;
        }

        .record-type-A { background: rgba(59, 130, 246, 0.1); color: #2563eb; }
        .record-type-AAAA { background: rgba(139, 92, 246, 0.1); color: #7c3aed; }
        .record-type-CNAME { background: rgba(16, 185, 129, 0.1); color: #059669; }
        .record-type-MX { background: rgba(245, 158, 11, 0.1); color: #d97706; }
        .record-type-TXT { background: rgba(236, 72, 153, 0.1); color: #db2777; }
        .record-type-NS { background: rgba(107, 114, 128, 0.1); color: #6b7280; }

        /* 空状态 */
        .empty-state {
            text-align: center;
            padding: 40px 0;
            color: var(--text-muted);
        }

        .empty-state .empty-icon {
            font-size: 40px;
            margin-bottom: 12px;
            opacity: 0.5;
        }

        .empty-state .empty-text { font-size: 14px; }

        /* 错误提示 */
        .error-message {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #dc2626;
            padding: 12px 16px;
            border-radius: var(--radius);
            font-size: 14px;
            margin-top: 12px;
        }

        /* 页面底部 */
        .page-footer {
            text-align: center;
            padding: 32px 16px;
            color: var(--text-muted);
            font-size: 13px;
        }

        /* 全部主域名列表 */
        .domain-list-section {
            margin-top: 24px;
            padding-bottom: 24px;
        }

        .domain-list-section .section-label {
            font-size: 13px;
            color: var(--text-muted);
            margin-bottom: 10px;
            text-align: center;
        }

        .domain-tags {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
        }

        .domain-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            background: var(--bg);
            border: 1px solid var(--border);
            border-radius: 20px;
            font-size: 13px;
            color: var(--text-light);
            cursor: pointer;
            transition: all 0.15s;
            font-family: "SFMono-Regular", Consolas, monospace;
        }

        .domain-tag:hover {
            border-color: var(--primary-light);
            color: var(--primary);
            background: rgba(59, 130, 246, 0.04);
        }

        .domain-tag .desc {
            font-size: 11px;
            color: var(--text-muted);
            font-family: inherit;
        }

        @media (max-width: 640px) {
            .page-header { padding: 36px 16px 28px; }
            .page-header h1 { font-size: 22px; }
            .page-header p { font-size: 14px; }

            .query-form { flex-direction: column; }
            .query-form .layui-btn { width: 100%; }

            .whois-grid { grid-template-columns: 1fr; }

            .dns-table { font-size: 12px; }
            .dns-table th,
            .dns-table td { padding: 8px 10px; }

            .domain-list-item { flex-wrap: wrap; }
            .domain-list-item .price-tag { margin: 0 8px 0 0; }
        }
    </style>
</head>
<body>

<!-- 页面头部 -->
<div class="page-header">
    <div style="max-width:960px;margin:0 auto;position:relative;">
        <div style="position:absolute;top:-36px;right:0;font-size:13px;opacity:0.85;">
            <a href="{{ main_url('/') }}" style="color:#fff;text-decoration:none;margin-right:16px;">首页</a>
            <a href="{{ main_url('user') }}" style="color:#fff;text-decoration:none;">用户中心</a>
        </div>
    </div>
    <h1>🔍 域名查询</h1>
    <p>输入前缀查询所有主域名可用性，或输入完整子域名精确查询</p>
</div>

<!-- 主容器 -->
<div class="main-container">

    <!-- 查询区域 -->
    <div class="query-section">
        <div class="query-card">
            <div class="query-tabs">
                <button class="query-tab active" data-tab="availability" onclick="switchTab('availability')">
                    可用性查询
                </button>
                <button class="query-tab" data-tab="whois" onclick="switchTab('whois')">
                    Whois 查询
                </button>
            </div>

            <div class="query-body">
                <!-- 可用性查询表单 -->
                <div id="form-availability" class="tab-content">
                    <form class="query-form" onsubmit="return queryAvailability(event)">
                        <input type="text" id="domain-input" class="layui-input" placeholder="输入前缀如 abc 查询所有主域名，或完整子域名如 blog.bang.fan" autocomplete="off">
                        <button type="submit" class="layui-btn layui-btn-primary" style="background:var(--primary);color:#fff;border:none;">查询可用性</button>
                    </form>
                    <div class="query-hint">
                        示例：
                        <span id="hint-loading" style="color:var(--text-muted);">加载中...</span>
                    </div>
                </div>

                <!-- Whois 查询表单 -->
                <div id="form-whois" class="tab-content" style="display:none;">
                    <form class="query-form" onsubmit="return queryWhois(event)">
                        <input type="text" id="whois-input" class="layui-input" placeholder="输入完整子域名，如 blog.bang.fan" autocomplete="off">
                        <button type="submit" class="layui-btn layui-btn-primary" style="background:var(--primary);color:#fff;border:none;">Whois 查询</button>
                    </form>
                    <div class="query-hint">
                        输入已注册或待查询的子域名，获取注册信息与 DNS 记录
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 加载中 -->
    <div class="loading-indicator" id="loading">
        <i class="layui-icon layui-anim layui-anim-rotate layui-anim-loop" style="font-size:28px;">&#xe63d;</i>
        <span>查询中，请稍候...</span>
    </div>

    <!-- 结果区域 -->
    <div class="result-section" id="result-section">
        <div class="result-card" id="result-card">
            <div id="result-content"></div>
        </div>
    </div>

    <!-- 推荐区域 -->
    <div class="recommend-section" id="recommend-section">
        <div class="recommend-card">
            <div class="recommend-title">💡 推荐域名</div>
            <ul class="domain-list" id="recommend-list"></ul>
            <div class="recommend-more" id="recommend-more" style="display:none;">
                <button type="button" class="load-more-btn" id="loadMoreBtn" onclick="loadMoreRecommendations()">加载更多</button>
            </div>
        </div>
    </div>

    <!-- 可申请的主域名列表 -->
    <div class="domain-list-section" id="domain-list-section">
        <div class="section-label">可申请子域名的主域名</div>
        <div class="domain-tags" id="domain-tags">
            <span style="color:var(--text-muted);font-size:13px;">加载中...</span>
        </div>
    </div>

</div>

<!-- 页面底部 -->
<div class="page-footer">
    <p>仅输入前缀可查询所有主域名可用性 &middot; 输入完整子域名查询单个域名 &middot; 数据实时获取</p>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script>
    // 服务端注入：当前登录用户（子域名模式下避免跨域 AJAX 检测登录状态）
    var currentUser = @json($currentUser);
    // 主域名登录页 URL（子域名模式下生成主域名绝对 URL，路径前缀模式下为相对路径）
    var loginUrl = '{{ main_url('user/login') }}';

    var currentTab = 'availability';

    // 推荐相关状态
    var recommendPrefix = '';
    var recommendDomainId = 0;
    var recommendPage = 1;
    var recommendLastPage = 1;
    var recommendLoading = false;

    // 当前查询的域名信息（用于申请弹窗）
    var currentQueryDomain = '';
    var currentQueryPrice = 0;
    var currentQueryIsPremium = false;
    var currentQueryDomainId = 0;

    // 免费域名注册最大年限（受后台设置控制，默认10）
    var freeMaxYears = 10;

    // 加载年限设置
    function loadYearSettings() {
        fetch('/api/domain/settings')
            .then(function(res) { return res.json(); })
            .then(function(json) {
                if (json.code === 0 && json.data) {
                    freeMaxYears = parseInt(json.data.free_max_years) || 10;
                }
            })
            .catch(function() {});
    }

    // 切换 Tab
    function switchTab(tab) {
        currentTab = tab;
        document.querySelectorAll('.query-tab').forEach(function(el) {
            el.classList.toggle('active', el.dataset.tab === tab);
        });
        document.getElementById('form-availability').style.display = tab === 'availability' ? '' : 'none';
        document.getElementById('form-whois').style.display = tab === 'whois' ? '' : 'none';
        hideResult();
    }

    // 跳转到 Whois 查询并自动查询指定域名
    function gotoWhois(domain) {
        switchTab('whois');
        document.getElementById('whois-input').value = domain;
        queryWhois(new Event('submit'));
    }

    // 填充示例域名
    function fillDomain(domain) {
        if (currentTab === 'availability') {
            document.getElementById('domain-input').value = domain;
            queryAvailability(new Event('submit'));
        } else {
            document.getElementById('whois-input').value = domain;
            queryWhois(new Event('submit'));
        }
    }

    // 显示/隐藏加载
    function showLoading() {
        document.getElementById('loading').classList.add('show');
        document.getElementById('result-section').classList.remove('show');
    }

    function hideLoading() {
        document.getElementById('loading').classList.remove('show');
    }

    function showResult(html) {
        document.getElementById('result-content').innerHTML = html;
        document.getElementById('result-section').classList.add('show');
    }

    function hideResult() {
        document.getElementById('result-section').classList.remove('show');
        hideRecommendations();
    }

    // 加载推荐域名
    function loadRecommendations(prefix, domainId) {
        recommendPrefix = prefix;
        recommendDomainId = domainId;
        recommendPage = 1;
        recommendLoading = false;

        fetchRecommendations(1, true);
    }

    // 加载更多推荐
    function loadMoreRecommendations() {
        if (recommendLoading || recommendPage >= recommendLastPage) return;
        fetchRecommendations(recommendPage + 1, false);
    }

    // 获取推荐数据
    function fetchRecommendations(page, reset) {
        if (!recommendPrefix || !recommendDomainId) return;
        recommendLoading = true;

        var url = '/api/domain/recommendations?prefix=' + encodeURIComponent(recommendPrefix)
            + '&domain_id=' + recommendDomainId
            + '&page=' + page
            + '&per_page=10';

        fetch(url)
            .then(function(res) { return res.json(); })
            .then(function(json) {
                recommendLoading = false;
                if (json.code !== 0 || !json.data) {
                    hideRecommendations();
                    return;
                }

                var items = json.data.items || [];
                var pagination = json.data.pagination || {};
                recommendPage = pagination.page || page;
                recommendLastPage = pagination.last_page || 1;

                if (items.length === 0) {
                    if (reset) hideRecommendations();
                    return;
                }

                var list = document.getElementById('recommend-list');
                if (reset) list.innerHTML = '';

                items.forEach(function(item) {
                    var priceText = '';
                    if (item.price > 0) {
                        priceText = '<span class="paid">¥' + item.price.toFixed(2) + '/年</span>';
                    } else {
                        priceText = '<span class="free">免费</span>';
                    }

                    var li = document.createElement('li');
                    li.className = 'domain-list-item';
                    li.innerHTML = '<span class="status-icon">✅</span>'
                        + '<span class="domain-name">' + escapeHtml(item.full_domain) + '</span>'
                        + '<span class="price-tag">' + priceText + '</span>'
                        + '<button type="button" class="apply-btn" onclick="showApplyModal(\'' + escapeHtml(item.full_domain) + '\', ' + item.price + ', ' + (item.is_premium ? 'true' : 'false') + ', ' + item.domain_id + ')">立即申请</button>';
                    list.appendChild(li);
                });

                // 显示推荐区域
                document.getElementById('recommend-section').classList.add('show');

                // 控制加载更多按钮
                var moreBtn = document.getElementById('recommend-more');
                if (recommendPage < recommendLastPage) {
                    moreBtn.style.display = '';
                } else {
                    moreBtn.style.display = 'none';
                }
            })
            .catch(function() {
                recommendLoading = false;
                if (reset) hideRecommendations();
            });
    }

    // 隐藏推荐区域
    function hideRecommendations() {
        document.getElementById('recommend-section').classList.remove('show');
        document.getElementById('recommend-list').innerHTML = '';
        document.getElementById('recommend-more').style.display = 'none';
        recommendPrefix = '';
        recommendDomainId = 0;
        recommendPage = 1;
        recommendLastPage = 1;
    }

    // 加载主域名列表
    function loadDomains() {
        fetch('/api/domain/domains')
            .then(function(res) { return res.json(); })
            .then(function(json) {
                if (json.code !== 0 || !json.data || json.data.length === 0) {
                    document.getElementById('domain-tags').innerHTML = '<span style="color:var(--text-muted);font-size:13px;">暂无可用主域名</span>';
                    return;
                }
                var html = '';
                json.data.forEach(function(item) {
                    html += '<span class="domain-tag" data-domain="' + item.domain + '">';
                    html += item.domain;
                    if (item.description) {
                        html += ' <span class="desc">— ' + escapeHtml(item.description) + '</span>';
                    }
                    html += '</span>';
                });
                document.getElementById('domain-tags').innerHTML = html;
                // 绑定点击事件
                document.querySelectorAll('.domain-tag').forEach(function(el) {
                    el.addEventListener('click', function() {
                        var domain = this.dataset.domain;
                        var full = 'sub.' + domain;
                        fillDomain(full);
                    });
                });
            })
            .catch(function() {
                document.getElementById('domain-tags').innerHTML = '<span style="color:var(--text-muted);font-size:13px;">加载失败</span>';
            });
    }

    // 加载示例域名
    function loadSuggestions() {
        fetch('/api/domain/suggestions')
            .then(function(res) { return res.json(); })
            .then(function(json) {
                var hintEl = document.querySelector('.query-hint');
                if (json.code !== 0 || !json.data || json.data.length === 0) {
                    hintEl.innerHTML = '示例：<span style="color:var(--text-muted);">暂无可用域名</span>';
                    return;
                }
                var html = '示例：';
                json.data.forEach(function(item) {
                    html += '<span onclick="fillDomain(\'' + escapeHtml(item.full_domain) + '\')">' + escapeHtml(item.full_domain) + '</span>';
                });
                hintEl.innerHTML = html;
            })
            .catch(function() {
                document.querySelector('.query-hint').innerHTML = '示例：<span style="color:var(--text-muted);">加载失败</span>';
            });
    }

    // 转义 HTML
    function escapeHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    // 可用性查询
    function queryAvailability(e) {
        if (e) e.preventDefault();
        var domain = document.getElementById('domain-input').value.trim();
        if (!domain) {
            layer.msg('请输入域名', { icon: 0, time: 1500 });
            return false;
        }

        // 不含 "." 视为仅前缀，调用批量查询接口遍历所有主域名
        if (domain.indexOf('.') === -1) {
            queryAvailabilityByPrefix(domain);
            return false;
        }

        showLoading();

        fetch('/api/domain/query?domain=' + encodeURIComponent(domain))
            .then(function(res) { return res.json(); })
            .then(function(json) {
                hideLoading();
                if (json.code !== 0) {
                    showResult('<div class="error-message">查询失败：' + escapeHtml(json.message || '未知错误') + '</div>');
                    return;
                }

                var data = json.data || {};
                var html = '';

                if (data.available) {
                    // 保存当前查询信息
                    currentQueryDomain = domain;
                    currentQueryPrice = data.price || 0;
                    currentQueryIsPremium = !!data.is_premium;
                    currentQueryDomainId = data.domain_id || 0;

                    var priceText = '';
                    if (currentQueryPrice > 0) {
                        priceText = '<span class="paid">¥' + currentQueryPrice.toFixed(2) + '/年</span>';
                    } else {
                        priceText = '<span class="free">免费</span>';
                    }

                    html = '<ul class="domain-list">';
                    html += '<li class="domain-list-item">';
                    html += '<span class="status-icon">✅</span>';
                    html += '<span class="domain-name">' + escapeHtml(domain) + ' 可申请</span>';
                    html += '<span class="price-tag">' + priceText + '</span>';
                    html += '<button type="button" class="apply-btn" onclick="showApplyModal(\'' + escapeHtml(domain) + '\', ' + currentQueryPrice + ', ' + (currentQueryIsPremium ? 'true' : 'false') + ', ' + currentQueryDomainId + ')">立即申请</button>';
                    html += '</li>';
                    html += '</ul>';

                    showResult(html);

                    // 加载推荐
                    var parts = domain.split('.');
                    var prefix = parts[0];
                    var domainId = data.domain_id || 0;
                    loadRecommendations(prefix, domainId);
                } else {
                    html = '<div class="unavailable-box">';
                    html += '<div class="status-icon">❌</div>';
                    html += '<div class="status-text fail">' + escapeHtml(domain) + ' 不可申请</div>';
                    html += '<div class="status-detail">' + escapeHtml(data.reason || '原因未知') + '</div>';
                    html += '<div style="margin-top:18px;">';
                    html += '<button type="button" class="layui-btn" style="background:var(--primary);color:#fff;border:none;" onclick="gotoWhois(\'' + escapeHtml(domain) + '\')">查询 Whois 信息</button>';
                    html += '</div>';
                    html += '</div>';

                    showResult(html);
                }
            })
            .catch(function(err) {
                hideLoading();
                showResult('<div class="error-message">网络错误，请稍后重试</div>');
            });

        return false;
    }

    // 仅前缀查询：遍历所有已启用主域名，批量展示可用性
    function queryAvailabilityByPrefix(prefix) {
        showLoading();
        hideRecommendations();

        fetch('/api/domain/batch-query?prefix=' + encodeURIComponent(prefix))
            .then(function(res) { return res.json(); })
            .then(function(json) {
                hideLoading();
                if (json.code !== 0) {
                    showResult('<div class="error-message">查询失败：' + escapeHtml(json.message || '未知错误') + '</div>');
                    return;
                }

                var data = json.data || {};
                var items = data.items || [];
                if (items.length === 0) {
                    showResult('<div class="empty-state"><div class="empty-icon">📭</div><div class="empty-text">暂无可用主域名</div></div>');
                    return;
                }

                // 统计可用数量
                var availableCount = 0;
                items.forEach(function(item) { if (item.available) availableCount++; });

                var html = '<div class="result-card-title">📋 前缀 "' + escapeHtml(prefix) + '" 查询结果 <span style="font-weight:400;font-size:13px;color:var(--text-muted);">（' + availableCount + '/' + items.length + ' 可申请）</span></div>';
                html += '<ul class="domain-list">';

                items.forEach(function(item) {
                    if (item.available) {
                        var priceText = '';
                        if (item.price > 0) {
                            priceText = '<span class="paid">¥' + item.price.toFixed(2) + '/年</span>';
                        } else {
                            priceText = '<span class="free">免费</span>';
                        }
                        html += '<li class="domain-list-item">';
                        html += '<span class="status-icon">✅</span>';
                        html += '<span class="domain-name">' + escapeHtml(item.full_domain) + '</span>';
                        html += '<span class="price-tag">' + priceText + '</span>';
                        html += '<button type="button" class="apply-btn" onclick="showApplyModal(\'' + escapeHtml(item.full_domain) + '\', ' + item.price + ', ' + (item.is_premium ? 'true' : 'false') + ', ' + item.domain_id + ')">立即申请</button>';
                        html += '</li>';
                    } else {
                        html += '<li class="domain-list-item">';
                        html += '<span class="status-icon">❌</span>';
                        html += '<span class="domain-name" style="color:var(--text-muted);">' + escapeHtml(item.full_domain) + '</span>';
                        html += '<span class="price-tag" style="color:var(--text-muted);">' + escapeHtml(item.reason || '不可申请') + '</span>';
                        html += '<button type="button" class="apply-btn disabled" disabled>不可申请</button>';
                        html += '</li>';
                    }
                });

                html += '</ul>';
                showResult(html);
            })
            .catch(function(err) {
                hideLoading();
                showResult('<div class="error-message">网络错误，请稍后重试</div>');
            });
    }

    // Whois 查询
    function queryWhois(e) {
        if (e) e.preventDefault();
        var domain = document.getElementById('whois-input').value.trim();
        if (!domain) {
            layer.msg('请输入域名', { icon: 0, time: 1500 });
            return false;
        }

        showLoading();

        fetch('/api/domain/whois?domain=' + encodeURIComponent(domain))
            .then(function(res) { return res.json(); })
            .then(function(json) {
                hideLoading();
                if (json.code !== 0) {
                    showResult('<div class="error-message">查询失败：' + escapeHtml(json.message || '未知错误') + '</div>');
                    return;
                }

                var data = json.data || {};
                var html = '';

                if (!data.registered) {
                    html += '<div class="unavailable-box">';
                    html += '<div class="status-icon">🔍</div>';
                    html += '<div class="status-text fail" style="color:var(--text-light);">' + escapeHtml(domain) + ' ' + (data.reason === 'blacklisted' ? '已被系统保留' : '未注册') + '</div>';
                    html += '<div class="status-detail">' + escapeHtml(data.message || '该域名尚未被注册') + '</div>';
                    html += '</div>';
                } else {
                    html += '<div class="result-card-title">📋 注册信息</div>';

                    var statusColor = '';
                    var statusEmoji = '';
                    if (data.status === 1) {
                        statusColor = '#16a34a';
                        statusEmoji = '🟢';
                    } else if (data.status === 0) {
                        statusColor = '#f59e0b';
                        statusEmoji = '🟡';
                    } else {
                        statusColor = '#6b7280';
                        statusEmoji = '⚪';
                    }

                    html += '<div class="whois-grid">';
                    html += '<div class="whois-item"><div class="label">域名</div><div class="value" style="font-family:monospace;">' + escapeHtml(data.domain) + '</div></div>';
                    html += '<div class="whois-item"><div class="label">状态</div><div class="value" style="color:' + statusColor + '">' + statusEmoji + ' ' + escapeHtml(data.status_text || '未知') + '</div></div>';
                    html += '<div class="whois-item"><div class="label">注册时间</div><div class="value">' + (data.create_time || '—') + '</div></div>';
                    html += '<div class="whois-item"><div class="label">过期时间</div><div class="value">' + (data.expired_at || '—') + '</div></div>';
                    html += '</div>';

                    // 注册者信息
                    if (data.registrant) {
                        html += '<div class="result-card-title" style="margin-top:16px;">👤 注册者信息</div>';
                        html += '<div class="whois-grid">';
                        html += '<div class="whois-item"><div class="label">用户名</div><div class="value">' + escapeHtml(data.registrant.username) + '</div></div>';
                        html += '<div class="whois-item"><div class="label">昵称</div><div class="value">' + escapeHtml(data.registrant.nickname) + '</div></div>';
                        html += '<div class="whois-item"><div class="label">邮箱</div><div class="value">' + escapeHtml(data.registrant.email) + '</div></div>';
                        html += '<div class="whois-item"><div class="label">电话</div><div class="value">' + escapeHtml(data.registrant.phone) + '</div></div>';
                        html += '</div>';
                    }

                    // DNS 记录（仅域名主人可见）
                    if (data.is_owner) {
                        var records = data.dns_records || [];
                        if (records.length > 0) {
                        html += '<div class="result-card-title" style="margin-top:20px;">🌐 DNS 记录 <span style="font-weight:400;font-size:13px;color:var(--text-muted);">（' + records.length + ' 条）</span></div>';
                        html += '<div style="overflow-x:auto;">';
                        html += '<table class="dns-table">';
                        html += '<thead><tr><th>类型</th><th>名称</th><th>值</th><th>TTL</th><th>优先级</th></tr></thead>';
                        html += '<tbody>';
                        records.forEach(function(rec) {
                            var typeClass = 'record-type-A';
                            if (rec.record_type === 'AAAA') typeClass = 'record-type-AAAA';
                            else if (rec.record_type === 'CNAME') typeClass = 'record-type-CNAME';
                            else if (rec.record_type === 'MX') typeClass = 'record-type-MX';
                            else if (rec.record_type === 'TXT') typeClass = 'record-type-TXT';
                            else if (rec.record_type === 'NS') typeClass = 'record-type-NS';

                            html += '<tr>';
                            html += '<td><span class="record-type ' + typeClass + '">' + escapeHtml(rec.record_type) + '</span></td>';
                            html += '<td>' + escapeHtml(rec.name || '') + '</td>';
                            html += '<td>' + escapeHtml(rec.value || '') + '</td>';
                            html += '<td>' + escapeHtml(rec.ttl !== undefined ? rec.ttl + 's' : '—') + '</td>';
                            html += '<td>' + (rec.priority !== undefined && rec.priority !== null ? rec.priority : '—') + '</td>';
                            html += '</tr>';
                        });
                        html += '</tbody></table>';
                        html += '</div>';
                        } else {
                            html += '<div class="empty-state" style="margin-top:12px;"><div class="empty-text">暂无 DNS 记录</div></div>';
                        }
                    }
                }

                showResult(html);
            })
            .catch(function(err) {
                hideLoading();
                showResult('<div class="error-message">网络错误，请稍后重试</div>');
            });

        return false;
    }

    // 检测响应是否因未登录被重定向（auth:web 中间件返回302，fetch自动跟随后url会变）
    function handleUnauthorized(res) {
        if (res.status === 401 || res.redirected) {
            layer.msg('请先登录后再申请域名', { icon: 0, time: 1500 }, function () {
                window.location.href = loginUrl;
            });
            return true;
        }
        return false;
    }

    // 检测用户登录状态（优先使用服务端注入的 currentUser，避免子域名跨域 AJAX）
    function checkLogin(callback) {
        if (currentUser) {
            callback();
        } else {
            layer.msg('请先登录后再申请域名', { icon: 0, time: 1500 }, function () {
                window.location.href = loginUrl;
            });
        }
    }

    // ===== 开通域名弹窗 =====
    function showApplyModal(domain, price, isPremium, domainId) {
        // 先检测登录状态，已登录才显示弹窗
        checkLogin(function() {
            showApplyModalInner(domain, price, isPremium, domainId);
        });
    }

    function showApplyModalInner(domain, price, isPremium, domainId) {
        var years = 1;
        var pricePerYear = price;
        var isFree = pricePerYear <= 0;

        // 构建弹窗 HTML
        var html = '<div style="padding:20px 24px;">';
        html += '<div style="text-align:center;margin-bottom:20px;">';
        html += '<div style="font-size:16px;font-weight:600;color:var(--text);">' + escapeHtml(domain) + '</div>';
        if (isFree) {
            html += '<div style="font-size:13px;color:#16a34a;margin-top:4px;">免费域名</div>';
        } else {
            html += '<div style="font-size:13px;color:#a16207;margin-top:4px;">¥' + pricePerYear.toFixed(2) + '/年' + (isPremium ? ' 溢价' : '') + '</div>';
        }
        html += '</div>';

        html += '<div class="layui-form-item">';
        html += '<label class="layui-form-label">注册年限</label>';
        html += '<div class="layui-input-block">';
        html += '<select id="applyYears" style="width:100%;height:38px;border:1px solid #e2e8f0;border-radius:4px;padding:0 12px;">';
        var maxYears = isFree ? freeMaxYears : 10;
        for (var y = 1; y <= maxYears; y++) {
            html += '<option value="' + y + '"' + (y === 1 ? ' selected' : '') + '>' + y + ' 年</option>';
        }
        html += '</select>';
        html += '</div>';
        html += '</div>';

        html += '<div class="layui-form-item">';
        html += '<label class="layui-form-label">费用总计</label>';
        html += '<div class="layui-input-block">';
        html += '<div id="applyTotalPrice" style="height:38px;line-height:38px;font-size:18px;font-weight:700;color:' + (isFree ? '#16a34a' : '#a16207') + ';">' + (isFree ? '免费' : '¥' + pricePerYear.toFixed(2)) + '</div>';
        html += '</div>';
        html += '</div>';

        if (!isFree) {
            html += '<div style="font-size:12px;color:var(--text-muted);text-align:center;margin-bottom:16px;">确认后将自动从余额中扣除</div>';
        }

        html += '<div style="text-align:center;">';
        html += '<button type="button" class="layui-btn" id="applyConfirmBtn" style="background:var(--primary);padding:0 40px;">确认开通</button>';
        html += '</div>';
        html += '</div>';

        layer.open({
            type: 1,
            title: '开通域名',
            area: ['420px', 'auto'],
            shade: 0.3,
            content: html,
            success: function () {
                // 年限变化时更新费用
                document.getElementById('applyYears').addEventListener('change', function () {
                    years = parseInt(this.value) || 1;
                    var total = pricePerYear * years;
                    var totalEl = document.getElementById('applyTotalPrice');
                    if (total <= 0) {
                        totalEl.textContent = '免费';
                        totalEl.style.color = '#16a34a';
                    } else {
                        totalEl.textContent = '¥' + total.toFixed(2);
                        totalEl.style.color = '#a16207';
                    }
                });

                // 确认开通
                document.getElementById('applyConfirmBtn').addEventListener('click', function () {
                    var btn = this;
                    btn.disabled = true;
                    btn.textContent = '处理中...';

                    // 先计算价格
                    fetch('/api/domain/calculate-price', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ domain: domain, years: years })
                    })
                    .then(function(res) {
                        if (handleUnauthorized(res)) throw new Error('Unauthorized');
                        return res.json();
                    })
                    .then(function(priceRes) {
                        if (priceRes.code !== 0) {
                            layer.msg(priceRes.message || '价格计算失败', { icon: 2 });
                            btn.disabled = false;
                            btn.textContent = '确认开通';
                            return;
                        }

                        // 提交申请
                        return fetch('/api/domain/apply', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({ domain: domain, years: years })
                        });
                    })
                    .then(function(res) {
                        if (!res) return null;
                        if (handleUnauthorized(res)) throw new Error('Unauthorized');
                        return res.json();
                    })
                    .then(function(res) {
                        if (!res) return;
                        if (res.code === 0) {
                            layer.msg(res.message || '申请成功', { icon: 1, time: 1500 }, function () {
                                layer.closeAll();
                                // 刷新查询结果
                                if (currentQueryDomain === domain) {
                                    queryAvailability(new Event('submit'));
                                }
                            });
                        } else {
                            layer.msg(res.message || '申请失败', { icon: 2 });
                            btn.disabled = false;
                            btn.textContent = '确认开通';
                        }
                    })
                    .catch(function() {
                        layer.msg('请求失败', { icon: 2 });
                        btn.disabled = false;
                        btn.textContent = '确认开通';
                    });
                });
            }
        });
    }

    // 页面加载后加载主域名列表和示例域名
    document.addEventListener('DOMContentLoaded', function() {
        loadDomains();
        loadSuggestions();
        loadYearSettings();
    });
</script>
</body>
</html>
