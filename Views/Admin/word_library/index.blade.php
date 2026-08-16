<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>词库管理</title>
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
                <div class="layui-row layui-col-space10" style="display:flex;align-items:center;gap:10px;flex-wrap:nowrap;">
                    <input type="text" id="keyword" name="keyword" placeholder="搜索词" class="layui-input" style="width:180px;" autocomplete="off">
                    <select id="cat_filter" name="cat_filter" style="width:140px;">
                        <option value="">全部分类</option>
                    </select>
                    <button type="button" class="layui-btn layui-btn-sm" id="searchBtn"><i class="layui-icon layui-icon-search"></i> 搜索</button>
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="addBtn"><i class="layui-icon layui-icon-add-1"></i> 添加词</button>
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-warm" id="presetBtn"><i class="layui-icon layui-icon-export"></i> 预置内置词</button>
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
        <span class="layui-badge layui-bg-green">启用</span>
        {{# } else { }}
        <span class="layui-badge layui-bg-gray">禁用</span>
        {{# } }}
    </script>
    <script type="text/html" id="actionTpl">
        <a class="layui-btn layui-btn-xs" lay-event="edit"><i class="layui-icon layui-icon-edit"></i> 编辑</a>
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

    // 加载分类筛选下拉
    function loadCategories() {
        $.get('/api/admin/cmspro/domainmanager/word-library/categories', function (res) {
            if (res.code === 0 && res.data) {
                var html = '<option value="">全部分类</option>';
                $.each(res.data, function (cat, count) {
                    html += '<option value="' + cat + '">' + cat + '（' + count + '）</option>';
                });
                $('#cat_filter').html(html);
                form.render('select');
            }
        });
    }
    loadCategories();

    // 渲染表格
    table.render({
        elem: '#table',
        url: '/api/admin/cmspro/domainmanager/word-library',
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
            { field: 'id', title: 'ID', width: 60 },
            { field: 'category', title: '分类', width: 120 },
            { field: 'word', title: '词', align: 'left' },
            { field: 'status', title: '状态', width: 80, templet: '#statusTpl' },
            { field: 'create_time', title: '创建时间', width: 170 },
            { title: '操作', width: 160, align: 'center', toolbar: '#actionTpl', fixed: 'right' }
        ]]
    });

    // 搜索
    $('#searchBtn').on('click', function () {
        table.reload('table', {
            where: {
                keyword: $('#keyword').val(),
                category: $('#cat_filter').val(),
            },
            page: { curr: 1 }
        });
    });

    // 添加词
    $('#addBtn').on('click', function () {
        var html = '<form class="layui-form" lay-filter="addForm" style="padding:25px 20px;">';
        html += '<div class="layui-form-item"><label class="layui-form-label">分类</label>';
        html += '<div class="layui-input-block"><select id="add_category" name="category" lay-verify="required" lay-filter="addCategory">';
        html += '<option value="">请选择分类</option>';
        html += '</select></div></div>';
        html += '<div class="layui-form-item"><label class="layui-form-label">词</label>';
        html += '<div class="layui-input-block"><input type="text" id="add_word" name="word" placeholder="如：hello" class="layui-input" lay-verify="required"></div></div>';
        html += '<div class="layui-form-item" style="text-align:center;margin-top:10px;">';
        html += '<button type="button" class="layui-btn" id="addSubmitBtn"><i class="layui-icon layui-icon-ok"></i> 添加</button></div>';
        html += '</form>';

        var index = layer.open({
            type: 1,
            title: '添加词',
            area: ['450px', '280px'],
            content: html,
            success: function () {
                // 加载分类选项到添加表单下拉框
                $.get('/api/admin/cmspro/domainmanager/word-library/categories', function (res) {
                    if (res.code === 0 && res.data) {
                        var optHtml = '<option value="">请选择分类</option>';
                        $.each(res.data, function (cat, count) {
                            optHtml += '<option value="' + cat + '">' + cat + '（' + count + '）</option>';
                        });
                        // 允许自定义输入新分类
                        optHtml += '<option value="__custom__">自定义分类...</option>';
                        $('#add_category').html(optHtml);
                        layui.form.render('select');
                    }
                });
                layui.form.render();
            }
        });

        // 自定义分类切换
        layui.form.on('select(addCategory)', function (data) {
            if (data.value === '__custom__') {
                if ($('#add_custom_category').length === 0) {
                    $('#add_category').parents('.layui-input-block').append('<input type="text" id="add_custom_category" placeholder="输入新分类名称" class="layui-input" style="margin-top:8px;">');
                }
                $('#add_custom_category').show().focus();
            } else {
                $('#add_custom_category').hide();
            }
        });

        $('#addSubmitBtn').off('click').on('click', function () {
            var category = $('#add_category').val();
            if (category === '__custom__') {
                category = $('#add_custom_category').val().trim();
            }
            var word = $('#add_word').val();
            if (!category) { layer.msg('请选择或输入分类', { icon: 2 }); return; }
            if (!word) { layer.msg('请输入词', { icon: 2 }); return; }
            $.ajax({
                url: '/api/admin/cmspro/domainmanager/word-library',
                type: 'POST',
                dataType: 'json',
                data: { category: category, word: word },
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg('添加成功', { icon: 1, time: 1000 }, function () {
                            layer.close(index);
                            table.reload('table');
                            loadCategories();
                        });
                    } else {
                        layer.msg(res.message || '添加失败', { icon: 2 });
                    }
                },
                error: function () { layer.msg('请求失败', { icon: 2 }); }
            });
        });
    });

    // 预置内置词
    $('#presetBtn').on('click', function () {
        layer.confirm('将内置词库（单拼/双拼/英文数字/寓意组合/高频词汇/行业词）导入到数据库中，已存在的词会跳过。确认操作？', {
            icon: 3, title: '提示'
        }, function (index) {
            var loadIdx = layer.load(2);
            $.ajax({
                url: '/api/admin/cmspro/domainmanager/word-library/preset',
                type: 'POST',
                dataType: 'json',
                success: function (res) {
                    layer.close(loadIdx);
                    if (res.code === 0) {
                        layer.msg(res.message || '预置完成', { icon: 1, time: 1500 }, function () {
                            table.reload('table');
                            loadCategories();
                        });
                    } else {
                        layer.msg(res.message || '预置失败', { icon: 2 });
                    }
                },
                error: function () {
                    layer.close(loadIdx);
                    layer.msg('请求失败', { icon: 2 });
                }
            });
            layer.close(index);
        });
    });

    // 工具条事件
    table.on('tool(table)', function (obj) {
        var data = obj.data;

        if (obj.event === 'edit') {
            var html = '<form class="layui-form" lay-filter="editForm" style="padding:25px 20px;">';
            html += '<div class="layui-form-item"><label class="layui-form-label">分类</label>';
            html += '<div class="layui-input-block"><select id="edit_category" name="category" lay-verify="required" lay-filter="editCategory">';
            html += '<option value="">请选择分类</option>';
            html += '</select></div></div>';
            html += '<div class="layui-form-item"><label class="layui-form-label">词</label>';
            html += '<div class="layui-input-block"><input type="text" id="edit_word" value="' + data.word + '" class="layui-input" lay-verify="required"></div></div>';
            html += '<div class="layui-form-item"><label class="layui-form-label">状态</label>';
            html += '<div class="layui-input-block"><select id="edit_status">';
            html += '<option value="1"' + (data.status === 1 ? ' selected' : '') + '>启用</option>';
            html += '<option value="0"' + (data.status === 0 ? ' selected' : '') + '>禁用</option>';
            html += '</select></div></div>';
            html += '<div class="layui-form-item" style="text-align:center;margin-top:10px;">';
            html += '<button type="button" class="layui-btn" id="editSubmitBtn"><i class="layui-icon layui-icon-ok"></i> 保存</button></div>';
            html += '</form>';

            var editCategory = data.category;
            var index = layer.open({
                type: 1,
                title: '编辑词',
                area: ['450px', '320px'],
                content: html,
                success: function () {
                    // 加载分类选项到编辑表单下拉框，并默认选中当前分类
                    $.get('/api/admin/cmspro/domainmanager/word-library/categories', function (res) {
                        if (res.code === 0 && res.data) {
                            var optHtml = '<option value="">请选择分类</option>';
                            var foundCurrent = false;
                            $.each(res.data, function (cat, count) {
                                var selected = cat === editCategory ? ' selected' : '';
                                if (cat === editCategory) foundCurrent = true;
                                optHtml += '<option value="' + cat + '"' + selected + '>' + cat + '（' + count + '）</option>';
                            });
                            if (!foundCurrent && editCategory) {
                                optHtml += '<option value="' + editCategory + '" selected>' + editCategory + '</option>';
                            }
                            optHtml += '<option value="__custom__">自定义分类...</option>';
                            $('#edit_category').html(optHtml);
                            layui.form.render('select');
                        }
                    });
                    layui.form.render();
                }
            });

            // 自定义分类切换
            layui.form.on('select(editCategory)', function (data) {
                if (data.value === '__custom__') {
                    if ($('#edit_custom_category').length === 0) {
                        $('#edit_category').parents('.layui-input-block').append('<input type="text" id="edit_custom_category" placeholder="输入新分类名称" class="layui-input" style="margin-top:8px;">');
                    }
                    $('#edit_custom_category').show().focus();
                } else {
                    $('#edit_custom_category').hide();
                }
            });

            $('#editSubmitBtn').off('click').on('click', function () {
                var category = $('#edit_category').val();
                if (category === '__custom__') {
                    category = $('#edit_custom_category').val().trim();
                }
                var word = $('#edit_word').val();
                var status = $('#edit_status').val();
                if (!category) { layer.msg('请选择或输入分类', { icon: 2 }); return; }
                if (!word) { layer.msg('请输入词', { icon: 2 }); return; }
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/word-library/' + data.id,
                    type: 'PUT',
                    dataType: 'json',
                    data: { category: category, word: word, status: status },
                    success: function (res) {
                        if (res.code === 0) {
                            layer.msg('更新成功', { icon: 1, time: 1000 }, function () {
                                layer.close(index);
                                table.reload('table');
                                loadCategories();
                            });
                        } else {
                            layer.msg(res.message || '更新失败', { icon: 2 });
                        }
                    },
                    error: function () { layer.msg('请求失败', { icon: 2 }); }
                });
            });
        } else if (obj.event === 'delete') {
            layer.confirm('确定删除词【' + data.word + '】吗？', { icon: 3, title: '提示' }, function (idx) {
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/word-library/' + data.id,
                    type: 'DELETE',
                    dataType: 'json',
                    success: function (res) {
                        if (res.code === 0) {
                            layer.msg('删除成功', { icon: 1, time: 1000 }, function () {
                                table.reload('table');
                                loadCategories();
                            });
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2 });
                        }
                    },
                    error: function () { layer.msg('请求失败', { icon: 2 }); }
                });
                layer.close(idx);
            });
        }
    });
});
</script>
</body>
</html>
