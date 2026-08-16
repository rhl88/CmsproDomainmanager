<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@if(isset($item))编辑黑名单 @else添加黑名单 @endif</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; padding: 0; overflow: hidden; }
        *, *::before, *::after { box-sizing: border-box; }
        .layui-form { height: 100%; }
        .layui-form > .layui-row { height: calc(100vh - 52px); overflow-y: auto; padding: 15px; margin: 0; }
        .bottom { height: 52px; background: #fff; border-top: 1px solid #e6e6e6; text-align: right; }
        .bottom .button-container { display: inline-block; line-height: 52px; padding-right: 15px; }
        .bottom .button-container button { margin-left: 10px; }
        .layui-form-label { white-space: nowrap; }
    </style>
</head>
<body>
    <form class="layui-form" lay-filter="blacklistForm">
        <input type="hidden" id="id" name="id" value="{{ isset($item) ? $item->id : '' }}">

        <div class="layui-row">
            <div class="layui-col-md12">
                <div class="layui-card-body layui-row">
                    <div class="layui-col-md12">
                        <div class="layui-form-item">
                            <label class="layui-form-label">主域名</label>
                            <div class="layui-input-block">
                                <select id="domain_id" name="domain_id" lay-verify="required" {{ isset($item) ? 'disabled' : '' }}>
                                    <option value="">请选择主域名</option>
                                </select>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">前缀</label>
                            <div class="layui-input-block">
                                <input type="text" id="prefix" name="prefix" lay-verify="required" placeholder="例如：test" class="layui-input" autocomplete="off" value="{{ isset($item) ? $item->prefix : '' }}">
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">禁止原因</label>
                            <div class="layui-input-block">
                                <input type="text" id="reason" name="reason" placeholder="黑名单原因说明" class="layui-input" autocomplete="off" value="{{ isset($item) ? $item->reason : '' }}">
                            </div>
                        </div>
                        @if(isset($item))
                        <div class="layui-form-item">
                            <label class="layui-form-label">状态</label>
                            <div class="layui-input-block">
                                <input type="checkbox" name="status" lay-filter="status" lay-skin="switch" lay-text="启用|禁用" value="1" {{ $item->status == 1 ? 'checked' : '' }}>
                            </div>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="bottom">
            <div class="button-container">
                <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit lay-filter="save">
                    <i class="layui-icon layui-icon-ok"></i> 提交
                </button>
                <button type="reset" class="layui-btn layui-btn-primary layui-btn-sm">
                    <i class="layui-icon layui-icon-refresh"></i> 清空
                </button>
            </div>
        </div>
    </form>

    <script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
    <script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
    <script>
    layui.use(['form', 'jquery'], function () {
        var form = layui.form, $ = layui.jquery;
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

        var editId = {{ isset($item) ? $item->id : 'null' }};
        var isEdit = editId !== null;

        // 加载主域名下拉（全部域名）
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
                            renderOptions(allItems);
                        }
                    }
                });
            }
            fetchPage(1);
        }
        function renderOptions(list) {
                var html = '<option value="">请选择主域名</option>';
                var selectedDomainId = {{ isset($item) ? $item->domain_id : 'null' }};
                $.each(list, function (i, item) {
                    var selected = selectedDomainId && item.id === selectedDomainId ? 'selected' : '';
                    html += '<option value="' + item.id + '" ' + selected + '>' + item.domain + '</option>';
                });
                $('#domain_id').html(html);
                form.render('select');
        }
        loadDomains();

        // 提交
        form.on('submit(save)', function (data) {
            var field = data.field;
            // 处理开关
            field.status = field.status ? 1 : 0;

            // 如果主域名被disabled（编辑），取原始值
            if (isEdit && $('#domain_id').is(':disabled')) {
                field.domain_id = {{ isset($item) ? $item->domain_id : 'null' }};
            }

            var url = isEdit ? '/api/admin/cmspro/domainmanager/blacklist/' + editId : '/api/admin/cmspro/domainmanager/blacklist';
            var method = isEdit ? 'PUT' : 'POST';

            $.ajax({
                url: url,
                type: method,
                dataType: 'json',
                contentType: 'application/json',
                data: JSON.stringify(field),
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg(isEdit ? '编辑成功' : '添加成功', { icon: 1, time: 1000 }, function () {
                            var index = parent.layer.getFrameIndex(window.name);
                            parent.layer.close(index);
                            parent.layui.table.reload('table');
                        });
                    } else {
                        layer.msg(res.message || '操作失败', { icon: 2, time: 1500 });
                    }
                },
                error: function () { layer.msg('请求失败', { icon: 2, time: 1500 }); }
            });
            return false;
        });
    });
    </script>
</body>
</html>
