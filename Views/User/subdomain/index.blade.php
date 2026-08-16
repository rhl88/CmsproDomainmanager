<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>我的子域名</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<body>
<div class="pear-container">
    {{-- 搜索条件卡 --}}
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="searchForm">
                <div class="layui-row layui-col-space10">
                    <div class="layui-col-md3">
                        <input type="text" id="keyword" name="keyword" placeholder="域名关键词" class="layui-input" autocomplete="off">
                    </div>
                    <div class="layui-col-md2">
                        <select id="status" name="status">
                            <option value="">全部状态</option>
                            <option value="0">待审核</option>
                            <option value="1">已开通</option>
                            <option value="2">已禁用</option>
                            <option value="3">已回收</option>
                        </select>
                    </div>
                    <div class="layui-col-md2">
                        <button type="button" class="layui-btn layui-btn-sm" id="searchBtn"><i class="layui-icon layui-icon-search"></i> 搜索</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="applyBtn"><i class="layui-icon layui-icon-add-1"></i> 申请子域名</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- 表格卡 --}}
    <div class="layui-card">
        <div class="layui-card-body">
            <table id="table" lay-filter="table"></table>
        </div>
    </div>

    @verbatim
    <script type="text/html" id="statusTpl">
        {{# if(d.status === 1){ }}
            {{# if(d.expired_at && new Date(d.expired_at.replace(/-/g,'/')) < new Date(Date.now() + 7*24*3600*1000)){ }}
            <span class="layui-badge layui-bg-orange">即将到期</span>
            {{# } else { }}
            <span class="layui-badge layui-bg-green">已开通</span>
            {{# } }}
        {{# } else if(d.status === 0){ }}
        <span class="layui-badge layui-bg-blue">待审核</span>
        {{# } else if(d.status === 2){ }}
        <span class="layui-badge layui-bg-gray">已禁用</span>
        {{# } else if(d.status === 3){ }}
        <span class="layui-badge layui-bg-black">已回收</span>
        {{# } }}
    </script>
    <script type="text/html" id="domainTpl">
        {{# if(d.domain){ }}
        {{ d.domain.domain }}
        {{# } }}
    </script>
    <script type="text/html" id="expiredAtTpl">
        {{# if(d.expired_at){ }}
            {{# if(d.status === 1 || d.status === 2){ }}
                {{# var exp = new Date(d.expired_at.replace(/-/g,'/')); var now = new Date(); var diff = Math.ceil((exp - now) / (24*3600*1000)); }}
                {{# if(diff < 0){ }}
                <span style="color:#ff5722;">{{ d.expired_at }}<br>已过期{{ -diff }}天</span>
                {{# } else if(diff <= 7){ }}
                <span style="color:#ff9800;">{{ d.expired_at }}<br>剩余{{ diff }}天</span>
                {{# } else { }}
                {{ d.expired_at }}
                {{# } }}
            {{# } else { }}
            {{ d.expired_at }}
            {{# } }}
        {{# } else { }}
        -
        {{# } }}
    </script>
    <script type="text/html" id="actionTpl">
        {{# if(d.status === 1){ }}
        <a class="layui-btn layui-btn-xs layui-btn-normal" lay-event="dns"><i class="layui-icon layui-icon-auz"></i> DNS管理</a>
        <a class="layui-btn layui-btn-xs layui-btn-warm" lay-event="renew"><i class="layui-icon layui-icon-refresh-3"></i> 续期</a>
        {{# } else if(d.status === 2){ }}
        <a class="layui-btn layui-btn-xs layui-btn-warm" lay-event="renew"><i class="layui-icon layui-icon-refresh-3"></i> 续期恢复</a>
        {{# } }}
    </script>
    @endverbatim
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'jquery'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer, $ = layui.jquery;

    // 免费域名续期最大年限（受后台设置控制，默认10）
    var freeRenewMaxYears = 10;

    // 加载年限设置
    $.get('/api/domain/settings', function (res) {
        if (res.code === 0 && res.data) {
            freeRenewMaxYears = parseInt(res.data.free_renew_max_years) || 10;
        }
    });

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    top.location.href = '/user/login';
                });
            }
        }
    });

    // 渲染表格
    table.render({
        elem: '#table',
        url: '/api/user/cmspro/domainmanager/subdomains',
        page: true,
        limit: 15,
        cols: [[
            { type: 'numbers', title: '序号' },
            { field: 'full_domain', title: '子域名', align: 'left' },
            { title: '主域名', align: 'left', templet: '#domainTpl' },
            { field: 'price', title: '价格(元)', align: 'center' },
            { field: 'status', title: '状态', align: 'center', templet: '#statusTpl' },
            { field: 'expired_at', title: '到期时间', align: 'center', templet: '#expiredAtTpl' },
            { field: 'create_time', title: '创建时间', align: 'center' },
            { title: '操作', width: 220, align: 'center', toolbar: '#actionTpl', fixed: 'right' }
        ]],
        parseData: function (res) {
            return {
                code: res.code === 0 ? 0 : 1,
                msg: res.message || '',
                count: res.data && res.data.pagination ? res.data.pagination.total : 0,
                data: res.data ? res.data.items : []
            };
        }
    });

    // 搜索
    $('#searchBtn').on('click', function () {
        table.reload('table', {
            where: {
                keyword: $('#keyword').val(),
                status: $('#status').val(),
            },
            page: { curr: 1 }
        });
    });

    // 申请子域名
    $('#applyBtn').on('click', function () {
        window.open('/domain');
    });

    // 工具条事件
    table.on('tool(table)', function (obj) {
        var data = obj.data;
        if (obj.event === 'dns') {
            window.location.href = '/user/cmspro/domainmanager/' + data.id + '/dns';
        } else if (obj.event === 'renew') {
            showRenewModal(data);
        }
    });

    // 续期弹层（原生弹层，下拉框由浏览器渲染，不受容器裁剪）
    function showRenewModal(data) {
        var pricePerYear = parseFloat(data.price) || 0;
        var isFree = pricePerYear <= 0;

        var options = '';
        var maxYears = isFree ? freeRenewMaxYears : 10;
        for (var y = 1; y <= maxYears; y++) {
            if (isFree) {
                options += '<option value="' + y + '">' + y + ' 年</option>';
            } else {
                options += '<option value="' + y + '">' + y + ' 年（¥' + (pricePerYear * y).toFixed(2) + '）</option>';
            }
        }

        var priceLine = isFree
            ? '<p style="margin:0 0 12px;color:#16a34a;">免费域名</p>'
            : '<p style="margin:0 0 12px;color:#a16207;">年费：¥' + pricePerYear.toFixed(2) + '/年</p>';
        var tipLine = isFree
            ? ''
            : '<div style="font-size:12px;color:#999;margin-bottom:14px;">确认后将自动从余额中扣除</div>';

        var modalHtml = ''
            + '<div id="renewMask" style="position:fixed;left:0;top:0;right:0;bottom:0;background:rgba(0,0,0,.4);z-index:99999;display:flex;align-items:center;justify-content:center;">'
            + '  <div style="width:400px;max-width:92%;background:#fff;border-radius:6px;box-shadow:0 4px 24px rgba(0,0,0,.2);overflow:visible;">'
            + '    <div style="padding:14px 20px;border-bottom:1px solid #eee;font-size:15px;font-weight:600;display:flex;justify-content:space-between;align-items:center;">'
            + '      <span>续期子域名</span>'
            + '      <span id="renewCloseBtn" style="cursor:pointer;color:#999;font-size:18px;line-height:1;">&times;</span>'
            + '    </div>'
            + '    <div style="padding:20px;">'
            + '      <p style="margin:0 0 12px;">子域名：<b>' + data.full_domain + '</b></p>'
            +        priceLine
            + '      <div style="margin-bottom:14px;">'
            + '        <label style="color:#666;">续期年限 <select id="renewYears" style="width:130px;height:32px;border:1px solid #e2e8f0;border-radius:4px;padding:0 6px;vertical-align:middle;">' + options + '</select></label>'
            + '      </div>'
            +        tipLine
            + '      <div style="text-align:right;">'
            + '        <button type="button" class="layui-btn layui-btn-primary" id="renewCancelBtn">取消</button>'
            + '        <button type="button" class="layui-btn" id="confirmRenewBtn">确认续期</button>'
            + '      </div>'
            + '    </div>'
            + '  </div>'
            + '</div>';

        var $modal = $(modalHtml);
        $('body').append($modal);

        function closeModal() { $modal.remove(); }

        $modal.find('#renewCloseBtn, #renewCancelBtn').on('click', closeModal);
        $modal.on('click', function (e) {
            if (e.target === this) closeModal();
        });
        $modal.find('#confirmRenewBtn').on('click', function () {
            var years = $modal.find('#renewYears').val();
            closeModal();
            doRenew(data.id, years);
        });
    }

    // 执行续期
    function doRenew(id, years) {
        var loadIdx = layer.load(2);
        $.ajax({
            url: '/api/user/cmspro/domainmanager/subdomains/' + id + '/renew',
            type: 'POST',
            data: { years: years },
            dataType: 'json',
            success: function (res) {
                layer.close(loadIdx);
                if (res.code === 0) {
                    layer.msg(res.message || '续期成功', { icon: 1, time: 1500 }, function () {
                        table.reload('table');
                    });
                } else {
                    layer.msg(res.message || '续期失败', { icon: 2 });
                }
            },
            error: function () {
                layer.close(loadIdx);
                layer.msg('请求失败', { icon: 2 });
            }
        });
    }

    // 工具栏刷新
    table.on('toolbar(table)', function (obj) {
        if (obj.event === 'refresh') {
            table.reload('table');
        }
    });
});
</script>
</body>
</html>
