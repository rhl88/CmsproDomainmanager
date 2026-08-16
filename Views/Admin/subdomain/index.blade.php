<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>子域名管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .layui-form-switch { margin-top: 0; }
    </style>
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
                    </div>
                    <div class="layui-col-md2" style="text-align:right;">
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="syncUnsyncedBtn"><i class="layui-icon layui-icon-refresh"></i> 同步DNS</button>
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
        {{# if(d.status === 0){ }}
        <span class="layui-badge layui-bg-blue">待审核</span>
        {{# } else if(d.status === 1){ }}
        <span class="layui-badge layui-bg-green">已开通</span>
        {{# } else if(d.status === 2){ }}
        <span class="layui-badge layui-bg-orange">已禁用</span>
        {{# } else if(d.status === 3){ }}
        <span class="layui-badge layui-bg-black">已回收</span>
        {{# } }}
    </script>
    <script type="text/html" id="dnsStatusTpl">
        {{# if(d.dns_provider_status === 'ENABLE' || d.dns_provider_status === 'NORMAL' || d.dns_provider_status === 'OK'){ }}
        <span class="layui-badge layui-bg-green">启用</span>
        {{# } else if(d.dns_provider_status === 'DISABLE' || d.dns_provider_status === 'PAUSE'){ }}
        <span class="layui-badge layui-bg-gray">暂停</span>
        {{# } else { }}
        <span class="layui-badge layui-bg-blue">{{ d.dns_provider_status || '未知' }}</span>
        {{# } }}
    </script>
    <script type="text/html" id="domainTpl">
        {{# if(d.domain){ }}
        {{ d.domain.domain }}
        {{# } }}
    </script>
    <script type="text/html" id="userTpl">
        {{# if(d.user){ }}
        {{ d.user.username }}
        {{# } else { }}
        {{ d.user_id }}
        {{# } }}
    </script>
    <script type="text/html" id="priceTpl">
        {{ parseFloat(d.price) > 0 ? '¥' + parseFloat(d.price).toFixed(2) : '免费' }}
        {{# if(d.is_premium === 1){ }}
        <span class="layui-badge layui-bg-orange">溢价</span>
        {{# } }}
    </script>
    <script type="text/html" id="actionTpl">
        <a class="layui-btn layui-btn-xs layui-btn-primary" lay-event="detail"><i class="layui-icon layui-icon-about"></i> 详情</a>
        {{# if(d.status === 0){ }}
        <a class="layui-btn layui-btn-xs layui-btn-warm" lay-event="approve"><i class="layui-icon layui-icon-ok-circle"></i> 审核通过</a>
        {{# } }}
        {{# if(d.status === 2){ }}
        <a class="layui-btn layui-btn-xs layui-btn-normal" lay-event="enable"><i class="layui-icon layui-icon-ok"></i> 启用</a>
        {{# } }}
        {{# if(d.status === 1){ }}
        <a class="layui-btn layui-btn-xs layui-btn-warm" lay-event="disable"><i class="layui-icon layui-icon-close"></i> 禁用</a>
        {{# } }}
        {{# if(d.status === 1 && !d.dns_provider_domain_id){ }}
        <a class="layui-btn layui-btn-xs layui-btn-normal" lay-event="sync"><i class="layui-icon layui-icon-refresh"></i> 同步</a>
        {{# } }}
        {{# if(d.dns_provider_domain_id){ }}
        <a class="layui-btn layui-btn-xs layui-btn-primary" lay-event="toggleDns"><i class="layui-icon layui-icon-set"></i> DNS</a>
        {{# } }}
        {{# if(d.status !== 3){ }}
        <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="recycle"><i class="layui-icon layui-icon-delete"></i> 回收</a>
        {{# } else { }}
        <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="delete"><i class="layui-icon layui-icon-delete"></i> 删除释放</a>
        {{# } }}
    </script>
    @endverbatim
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'jquery'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer, $ = layui.jquery;
    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    top.location.href = '/admin/login';
                });
            }
        }
    });

    // 渲染表格
    table.render({
        elem: '#table',
        url: '/api/admin/cmspro/domainmanager/subdomains',
        page: true,
        limit: 15,
        parseData: function (res) {
            return {
                code: res.code === 0 ? 0 : 1,
                msg: res.message || '',
                count: res.data && res.data.pagination ? res.data.pagination.total : 0,
                data: res.data ? res.data.items : []
            };
        },
        cols: [[
            { type: 'numbers', title: '序号' },
            { field: 'id', title: 'ID', width: 70 },
            { field: 'full_domain', title: '完整域名', align: 'left', width: 220 },
            { field: 'domain_name', title: '所属主域名', align: 'left', templet: '#domainTpl' },
            { field: 'user_id', title: '用户', width: 100, templet: '#userTpl' },
            { field: 'price', title: '价格', width: 120, templet: '#priceTpl' },
            { field: 'status', title: '状态', width: 90, templet: '#statusTpl' },
            { field: 'dns_provider_status', title: 'DNS状态', width: 90, templet: '#dnsStatusTpl' },
            { field: 'expired_at', title: '到期时间', width: 170 },
            { field: 'create_time', title: '创建时间', width: 170 },
            { title: '操作', width: 350, align: 'center', toolbar: '#actionTpl', fixed: 'right' }
        ]]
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

    // 批量同步未同步的子域名
    $('#syncUnsyncedBtn').on('click', function () {
        layer.confirm('确定将所有已开通但未同步到DNS的子域名进行同步吗？', { icon: 3, title: '批量同步' }, function (index) {
            var loadIdx = layer.load(1);
            $.ajax({
                url: '/api/admin/cmspro/domainmanager/subdomains/sync-unsynced',
                type: 'POST',
                dataType: 'json',
                success: function (res) {
                    layer.close(loadIdx);
                    if (res.code === 0) {
                        var data = res.data || {};
                        var msg = res.message || '同步完成';
                        if (data.errors && data.errors.length > 0) {
                            msg += '<br><br>失败详情：<br>' + data.errors.join('<br>');
                        }
                        layer.msg(msg, { icon: 1, time: 3000 }, function () {
                            table.reload('table');
                        });
                    } else {
                        layer.msg(res.message || '同步失败', { icon: 2, time: 1500 });
                    }
                },
                error: function () {
                    layer.close(loadIdx);
                    layer.msg('请求失败', { icon: 2, time: 1500 });
                }
            });
            layer.close(index);
        });
    });

    // 工具条事件
    table.on('tool(table)', function (obj) {
        var data = obj.data;

        if (obj.event === 'detail') {
            layer.open({
                type: 2,
                title: '子域名详情',
                area: ['600px', '500px'],
                content: '/admin/cmspro/domainmanager/subdomains/' + data.id,
                end: function () { table.reload('table'); }
            });
        } else if (obj.event === 'approve') {
            layer.confirm('确定审核通过子域名【' + data.full_domain + '】吗？', { icon: 3, title: '提示' }, function (index) {
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/subdomains/' + data.id + '/status',
                    type: 'PUT',
                    dataType: 'json',
                    data: { status: 1 },
                    success: function (res) {
                        if (res.code === 0) {
                            layer.msg(res.message || '审核通过', { icon: 1, time: 1000 }, function () {
                                table.reload('table');
                            });
                        } else {
                            layer.msg(res.message || '操作失败', { icon: 2, time: 1500 });
                        }
                    },
                    error: function () { layer.msg('请求失败', { icon: 2, time: 1500 }); }
                });
                layer.close(index);
            });
        } else if (obj.event === 'enable') {
            $.ajax({
                url: '/api/admin/cmspro/domainmanager/subdomains/' + data.id + '/status',
                type: 'PUT',
                dataType: 'json',
                data: { status: 1 },
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg(res.message || '已启用', { icon: 1, time: 1000 }, function () {
                            table.reload('table');
                        });
                    } else {
                        layer.msg(res.message || '操作失败', { icon: 2, time: 1500 });
                    }
                },
                error: function () { layer.msg('请求失败', { icon: 2, time: 1500 }); }
            });
        } else if (obj.event === 'disable') {
            layer.confirm('确定禁用子域名【' + data.full_domain + '】吗？', { icon: 3, title: '提示' }, function (index) {
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/subdomains/' + data.id + '/status',
                    type: 'PUT',
                    dataType: 'json',
                    data: { status: 2 },
                    success: function (res) {
                        if (res.code === 0) {
                            layer.msg(res.message || '已禁用', { icon: 1, time: 1000 }, function () {
                                table.reload('table');
                            });
                        } else {
                            layer.msg(res.message || '操作失败', { icon: 2, time: 1500 });
                        }
                    },
                    error: function () { layer.msg('请求失败', { icon: 2, time: 1500 }); }
                });
                layer.close(index);
            });
        } else if (obj.event === 'recycle') {
            layer.confirm('确定回收子域名【' + data.full_domain + '】吗？回收后不可恢复。', { icon: 3, title: '警告' }, function (index) {
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/subdomains/' + data.id + '/recycle',
                    type: 'POST',
                    dataType: 'json',
                    success: function (res) {
                        if (res.code === 0) {
                            layer.msg(res.message || '已回收', { icon: 1, time: 1000 }, function () {
                                table.reload('table');
                            });
                        } else {
                            layer.msg(res.message || '操作失败', { icon: 2, time: 1500 });
                        }
                    },
                    error: function () { layer.msg('请求失败', { icon: 2, time: 1500 }); }
                });
                layer.close(index);
            });
        } else if (obj.event === 'delete') {
            layer.confirm('确定彻底删除子域名【' + data.full_domain + '】吗？删除后将释放该域名供重新申请，此操作不可恢复。', { icon: 3, title: '危险操作' }, function (index) {
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/subdomains/' + data.id,
                    type: 'DELETE',
                    dataType: 'json',
                    success: function (res) {
                        if (res.code === 0) {
                            layer.msg(res.message || '已删除并释放', { icon: 1, time: 1000 }, function () {
                                table.reload('table');
                            });
                        } else {
                            layer.msg(res.message || '操作失败', { icon: 2, time: 1500 });
                        }
                    },
                    error: function () { layer.msg('请求失败', { icon: 2, time: 1500 }); }
                });
                layer.close(index);
            });
        } else if (obj.event === 'sync') {
            layer.confirm('确定同步子域名【' + data.full_domain + '】到DNS服务商吗？', { icon: 3, title: '同步' }, function (index) {
                var loadIdx = layer.load(1);
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/subdomains/' + data.id + '/sync',
                    type: 'POST',
                    dataType: 'json',
                    success: function (res) {
                        layer.close(loadIdx);
                        if (res.code === 0) {
                            layer.msg(res.message || '同步成功', { icon: 1, time: 1000 }, function () {
                                table.reload('table');
                            });
                        } else {
                            layer.msg(res.message || '同步失败', { icon: 2, time: 1500 });
                        }
                    },
                    error: function () {
                        layer.close(loadIdx);
                        layer.msg('请求失败', { icon: 2, time: 1500 });
                    }
                });
                layer.close(index);
            });
        } else if (obj.event === 'toggleDns') {
            var dnsLabel = (data.dns_provider_status === 'ENABLE' || data.dns_provider_status === 'NORMAL') ? '暂停' : '启用';
            layer.confirm('确定' + dnsLabel + '子域名【' + data.full_domain + '】的DNS解析吗？', { icon: 3, title: '提示' }, function (index) {
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/subdomains/' + data.id + '/toggle-dns',
                    type: 'PUT',
                    dataType: 'json',
                    success: function (res) {
                        if (res.code === 0) {
                            layer.msg(res.message || 'DNS状态已更新', { icon: 1, time: 1000 }, function () {
                                table.reload('table');
                            });
                        } else {
                            layer.msg(res.message || '操作失败', { icon: 2, time: 1500 });
                        }
                    },
                    error: function () { layer.msg('请求失败', { icon: 2, time: 1500 }); }
                });
                layer.close(index);
            });
        }
    });
});
</script>
</body>
</html>
