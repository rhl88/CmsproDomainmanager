<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>主域名管理</title>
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
                            <option value="1">已启用</option>
                            <option value="0">已禁用</option>
                        </select>
                    </div>
                    <div class="layui-col-md2">
                        <button type="button" class="layui-btn layui-btn-sm" id="searchBtn"><i class="layui-icon layui-icon-search"></i> 搜索</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="addBtn"><i class="layui-icon layui-icon-add-1"></i> 添加域名</button>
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
        <span class="layui-badge layui-bg-green">已启用</span>
        {{# } else { }}
        <span class="layui-badge layui-bg-gray">已禁用</span>
        {{# } }}
    </script>
    <script type="text/html" id="remarkTpl">
        {{# if(d.remark){ }}
        <span class="layui-badge layui-bg-blue" title="{{ d.remark }}">已备注</span>
        {{# } else { }}
        <span class="layui-badge layui-bg-gray">无</span>
        {{# } }}
    </script>
    <script type="text/html" id="actionTpl">
        <a class="layui-btn layui-btn-xs" lay-event="edit"><i class="layui-icon layui-icon-edit"></i> 编辑</a>
        <a class="layui-btn layui-btn-xs layui-btn-normal" lay-event="remark"><i class="layui-icon layui-icon-note"></i> 备注</a>
        <a class="layui-btn layui-btn-xs layui-btn-warm" lay-event="sync"><i class="layui-icon layui-icon-ok-circle"></i> 同步DNS</a>
        <a class="layui-btn layui-btn-xs layui-btn-primary" lay-event="verify"><i class="layui-icon layui-icon-ok"></i> 验证DNS</a>
        <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="delete"><i class="layui-icon layui-icon-delete"></i> 删除</a>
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
        url: '/api/admin/cmspro/domainmanager/domains',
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
            { field: 'domain', title: '主域名', align: 'left', width: 200 },
            { field: 'description', title: '描述', align: 'left' },
            { field: 'remark', title: '备注', width: 100, align: 'center', templet: '#remarkTpl' },
            { field: 'dns_provider', title: 'DNS服务商', width: 120, templet: function (d) {
                return 'DNSPod';
            }},
            { field: 'apply_count', title: '已申请数', width: 100 },
            { field: 'max_subdomains', title: '最大限制', width: 100, templet: function (d) {
                return d.max_subdomains > 0 ? d.max_subdomains : '不限';
            }},
            { field: 'status', title: '状态', width: 90, templet: '#statusTpl' },
            { field: 'create_time', title: '创建时间', width: 170 },
            { title: '操作', width: 430, align: 'center', toolbar: '#actionTpl', fixed: 'right' }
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

    // 添加
    $('#addBtn').on('click', function () {
        layer.open({
            type: 2,
            title: '添加主域名',
            area: ['550px', '500px'],
            content: '/admin/cmspro/domainmanager/create',
            end: function () { table.reload('table'); }
        });
    });

    // 工具条事件
    table.on('tool(table)', function (obj) {
        var data = obj.data;

        if (obj.event === 'edit') {
            layer.open({
                type: 2,
                title: '编辑主域名',
                area: ['550px', '550px'],
                content: '/admin/cmspro/domainmanager/' + data.id + '/edit',
                end: function () { table.reload('table'); }
            });
        } else if (obj.event === 'remark') {
            // 快捷编辑备注弹窗
            layer.open({
                type: 1,
                title: '编辑维护备注 — ' + data.domain,
                area: ['520px', '320px'],
                shade: [0.5, '#000'],
                shadeClose: 0,
                closeBtn: 1,
                content: '<div style="padding:15px;">'
                    + '<div style="margin-bottom:10px;color:#666;font-size:13px;">记录维护信息，如购买渠道、续费提醒、负责人等（最多 2000 字）</div>'
                    + '<textarea id="remarkContent" class="layui-textarea" style="height:160px;min-height:160px;" placeholder="请输入维护备注...">' + (data.remark ? data.remark.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') : '') + '</textarea>'
                    + '<div style="text-align:right;margin-top:12px;">'
                    + '<button type="button" class="layui-btn layui-btn-normal layui-btn-sm" id="remarkSaveBtn"><i class="layui-icon layui-icon-ok"></i> 保存</button>'
                    + '<button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="remarkCancelBtn" style="margin-left:8px;">取消</button>'
                    + '</div>'
                    + '</div>',
                success: function (layero) {
                    var saveBtn = layero.find('#remarkSaveBtn');
                    var cancelBtn = layero.find('#remarkCancelBtn');
                    saveBtn.on('click', function () {
                        var remarkVal = layero.find('#remarkContent').val();
                        var saveIndex = layer.load(2);
                        $.ajax({
                            url: '/api/admin/cmspro/domainmanager/domains/' + data.id + '/remark',
                            type: 'PATCH',
                            dataType: 'json',
                            contentType: 'application/json',
                            data: JSON.stringify({ remark: remarkVal }),
                            success: function (res) {
                                layer.close(saveIndex);
                                if (res.code === 0) {
                                    layer.msg('备注更新成功', { icon: 1, time: 1000 }, function () {
                                        layer.closeAll();
                                        table.reload('table');
                                    });
                                } else {
                                    layer.msg(res.message || '更新失败', { icon: 2 });
                                }
                            },
                            error: function () {
                                layer.close(saveIndex);
                                layer.msg('请求失败', { icon: 2 });
                            }
                        });
                    });
                    cancelBtn.on('click', function () {
                        layer.closeAll();
                    });
                }
            });
        } else if (obj.event === 'sync') {
            var syncIndex = layer.load(2);
            $.ajax({
                url: '/api/admin/cmspro/domainmanager/domains/' + data.id + '/sync-to-provider',
                type: 'POST',
                dataType: 'json',
                success: function (res) {
                    layer.close(syncIndex);
                    if (res.code === 0) {
                        layer.msg('同步成功，可点击验证DNS确认', { icon: 1, time: 2000 }, function () {
                            table.reload('table');
                        });
                    } else {
                        layer.msg(res.message || '同步失败', { icon: 2 });
                    }
                },
                error: function () {
                    layer.close(syncIndex);
                    layer.msg('请求失败', { icon: 2 });
                }
            });
        } else if (obj.event === 'verify') {
            $.ajax({
                url: '/api/admin/cmspro/domainmanager/domains/' + data.id + '/verify-dns',
                type: 'POST',
                dataType: 'json',
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg('DNS验证成功', { icon: 1 });
                    } else {
                        layer.msg(res.message || '验证失败', { icon: 2 });
                    }
                },
                error: function () { layer.msg('请求失败', { icon: 2 }); }
            });
        } else if (obj.event === 'delete') {
            layer.confirm('确定删除主域名【' + data.domain + '】吗？', { icon: 3, title: '提示' }, function (index) {
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/domains/' + data.id,
                    type: 'DELETE',
                    dataType: 'json',
                    success: function (res) {
                        if (res.code === 0) {
                            layer.msg(res.message || '删除成功', { icon: 1, time: 1000 }, function () {
                                table.reload('table');
                            });
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2 });
                        }
                    },
                    error: function () { layer.msg('请求失败', { icon: 2 }); }
                });
                layer.close(index);
            });
        }
    });
});
</script>
</body>
</html>
