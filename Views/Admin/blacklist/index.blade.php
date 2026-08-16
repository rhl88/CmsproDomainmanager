<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>黑名单管理</title>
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
                        <select id="domain_id" name="domain_id">
                            <option value="">全部主域名</option>
                        </select>
                    </div>
                    <div class="layui-col-md3">
                        <input type="text" id="keyword" name="keyword" placeholder="前缀关键词" class="layui-input" autocomplete="off">
                    </div>
                    <div class="layui-col-md3">
                        <button type="button" class="layui-btn layui-btn-sm" id="searchBtn"><i class="layui-icon layui-icon-search"></i> 搜索</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="addBtn"><i class="layui-icon layui-icon-add-1"></i> 添加黑名单</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-warm" id="batchAddBtn"><i class="layui-icon layui-icon-upload"></i> 批量添加</button>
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
    <script type="text/html" id="actionTpl">
        <a class="layui-btn layui-btn-xs" lay-event="edit"><i class="layui-icon layui-icon-edit"></i> 编辑</a>
        <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="delete"><i class="layui-icon layui-icon-delete"></i> 删除</a>
    </script>
    @endverbatim
</div>

{{-- 批量添加的 HTML 模板 --}}
<script type="text/html" id="batchFormHtml">
<div style="padding: 20px;">
    <form class="layui-form" lay-filter="batchForm">
        <div class="layui-form-item">
            <label class="layui-form-label">主域名</label>
            <div class="layui-input-block">
                <select id="batch_domain_id" name="domain_id" lay-verify="required">
                    <option value="">请选择主域名</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">前缀列表</label>
            <div class="layui-input-block">
                <textarea id="batch_prefixes" name="prefixes" placeholder="每行输入一个前缀，例如：&#10;test&#10;api&#10;dev" class="layui-textarea" style="height: 160px;"></textarea>
                <div style="color: #999; font-size: 12px; margin-top: 5px;">每行一个前缀，系统会自动去重</div>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">禁止原因</label>
            <div class="layui-input-block">
                <input type="text" id="batch_reason" name="reason" placeholder="黑名单原因说明" class="layui-input" autocomplete="off">
            </div>
        </div>
    </form>
</div>
</script>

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

    // 加载主域名下拉
    function loadDomains() {
        var allItems = [];
        function fetchPage(page) {
            $.get('/api/admin/cmspro/domainmanager/domains?limit=100&page=' + page, function (res) {
                if (res.code === 0 && res.data) {
                    var items = res.data.items || [];
                    allItems = allItems.concat(items);
                    if (items.length === 100 && res.data.pagination && page < res.data.pagination.last_page) {
                        fetchPage(page + 1);
                    } else {
                        renderDomainOptions(allItems);
                    }
                }
            });
        }
        fetchPage(1);
    }
    function renderDomainOptions(list) {
        var html = '<option value="">全部主域名</option>';
        $.each(list, function (i, item) {
            html += '<option value="' + item.id + '">' + item.domain + '</option>';
        });
        $('#domain_id').html(html);
        form.render('select');
    }
    loadDomains();

    // 渲染表格
    table.render({
        elem: '#table',
        url: '/api/admin/cmspro/domainmanager/blacklist',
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
            { field: 'domain_name', title: '所属主域名', align: 'left', width: 160, templet: function (d) {
                return d.domain ? d.domain.domain : '-';
            }},
            { field: 'prefix', title: '前缀', align: 'left', width: 160 },
            { field: 'reason', title: '禁止原因', align: 'left' },
            { field: 'status', title: '状态', width: 90, templet: '#statusTpl' },
            { field: 'create_time', title: '创建时间', width: 170 },
            { title: '操作', width: 170, align: 'center', toolbar: '#actionTpl', fixed: 'right' }
        ]]
    });

    // 搜索
    $('#searchBtn').on('click', function () {
        table.reload('table', {
            where: {
                domain_id: $('#domain_id').val(),
                keyword: $('#keyword').val(),
            },
            page: { curr: 1 }
        });
    });

    // 添加
    $('#addBtn').on('click', function () {
        layer.open({
            type: 2,
            title: '添加黑名单',
            area: ['550px', '450px'],
            content: '/admin/cmspro/domainmanager/blacklist/create',
            end: function () { table.reload('table'); }
        });
    });

    // 批量添加
    $('#batchAddBtn').on('click', function () {
        layer.open({
            type: 1,
            title: '批量添加黑名单',
            area: ['550px', '450px'],
            content: $('#batchFormHtml').html(),
            btn: ['提交', '取消'],
            yes: function (index, layero) {
                var domainId = $('#batch_domain_id').val();
                var prefixes = $('#batch_prefixes').val();
                var reason = $('#batch_reason').val();

                if (!domainId) { layer.msg('请选择主域名', { icon: 2 }); return; }
                if (!prefixes || !$.trim(prefixes)) { layer.msg('请输入前缀', { icon: 2 }); return; }

                var loadIdx = layer.load(2);
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/blacklist/batch',
                    type: 'POST',
                    dataType: 'json',
                    data: JSON.stringify({
                        domain_id: domainId,
                        prefixes: prefixes,
                        reason: reason
                    }),
                    contentType: 'application/json',
                    success: function (res) {
                        layer.close(loadIdx);
                        if (res.code === 0) {
                            layer.msg(res.message || '批量添加成功', { icon: 1, time: 1500 }, function () {
                                layer.close(index);
                                table.reload('table');
                            });
                        } else {
                            layer.msg(res.message || '操作失败', { icon: 2 });
                        }
                    },
                    error: function () {
                        layer.close(loadIdx);
                        layer.msg('请求失败', { icon: 2 });
                    }
                });
            },
            cancel: function (index) {
                layer.close(index);
            },
            success: function (layero) {
                // 加载主域名下拉
                function loadBatchDomains() {
                    var allItems = [];
                    function fetchPage(page) {
                        $.get('/api/admin/cmspro/domainmanager/domains?limit=100&page=' + page, function (res) {
                            if (res.code === 0 && res.data) {
                                var items = res.data.items || [];
                                allItems = allItems.concat(items);
                                if (items.length === 100 && res.data.pagination && page < res.data.pagination.last_page) {
                                    fetchPage(page + 1);
                                } else {
                                    var html = '<option value="">请选择主域名</option>';
                                    $.each(allItems, function (i, item) {
                                        html += '<option value="' + item.id + '">' + item.domain + '</option>';
                                    });
                                    $('#batch_domain_id').html(html);
                                    layui.form.render('select');
                                }
                            }
                        });
                    }
                    fetchPage(1);
                }
                loadBatchDomains();
            }
        });
    });

    // 工具条事件
    table.on('tool(table)', function (obj) {
        var data = obj.data;

        if (obj.event === 'edit') {
            layer.open({
                type: 2,
                title: '编辑黑名单',
                area: ['550px', '450px'],
                content: '/admin/cmspro/domainmanager/blacklist/' + data.id + '/edit',
                end: function () { table.reload('table'); }
            });
        } else if (obj.event === 'delete') {
            layer.confirm('确定删除该黑名单记录吗？', { icon: 3, title: '提示' }, function (index) {
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/blacklist/' + data.id,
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
