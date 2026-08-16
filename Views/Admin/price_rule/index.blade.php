<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>定价规则</title>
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
                    <div class="layui-col-md2">
                        <select id="domain_id" name="domain_id">
                            <option value="">全部主域名</option>
                        </select>
                    </div>
                    <div class="layui-col-md2">
                        <select id="type" name="type">
                            <option value="">全部类型</option>
                            <option value="premium">溢价</option>
                            <option value="reserved">保留</option>
                        </select>
                    </div>
                    <div class="layui-col-md4">
                        <button type="button" class="layui-btn layui-btn-sm" id="searchBtn"><i class="layui-icon layui-icon-search"></i> 搜索</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="addBtn"><i class="layui-icon layui-icon-add-1"></i> 添加规则</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-warm" id="batchAddBtn"><i class="layui-icon layui-icon-upload"></i> 批量添加</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="libBtn"><i class="layui-icon layui-icon-list"></i> 词库管理</button>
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
    <script type="text/html" id="domainTpl">
        {{# if(d.domain){ }}
        {{ d.domain.domain }}
        {{# } }}
    </script>
    <script type="text/html" id="typeTpl">
        {{# if(d.price_type === 'premium'){ }}
        <span class="layui-badge layui-bg-orange">溢价</span>
        {{# } else if(d.price_type === 'reserved'){ }}
        <span class="layui-badge layui-bg-blue">保留</span>
        {{# } }}
    </script>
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

    // 获取URL参数中的domain_id
    var urlDomainId = new URLSearchParams(window.location.search).get('domain_id');

    // 加载域名下拉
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
            var selected = urlDomainId && parseInt(item.id) === parseInt(urlDomainId) ? 'selected' : '';
            html += '<option value="' + item.id + '" ' + selected + '>' + item.domain + '</option>';
        });
        $('#domain_id').html(html);
        form.render('select');
        // 如果URL指定了domain_id，自动筛选
        if (urlDomainId) {
            table.reload('table', {
                where: { domain_id: urlDomainId },
                page: { curr: 1 }
            });
        }
    }
    loadDomains();

    // 渲染表格
    table.render({
        elem: '#table',
        url: '/api/admin/cmspro/domainmanager/price-rules',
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
            { field: 'domain_name', title: '所属主域名', align: 'left', width: 150, templet: '#domainTpl' },
            { field: 'prefix_pattern', title: '前缀模式', align: 'left', width: 150 },
            { field: 'name', title: '名称', align: 'left' },
            { field: 'price', title: '价格', width: 100 },
            { field: 'price_type', title: '类型', width: 80, templet: '#typeTpl' },
            { field: 'status', title: '状态', width: 80, templet: '#statusTpl' },
            { field: 'create_time', title: '创建时间', width: 170 },
            { title: '操作', width: 160, align: 'center', toolbar: '#actionTpl', fixed: 'right' }
        ]]
    });

    // 搜索
    $('#searchBtn').on('click', function () {
        table.reload('table', {
            where: {
                domain_id: $('#domain_id').val(),
                type: $('#type').val(),
            },
            page: { curr: 1 }
        });
    });

    // 添加
    $('#addBtn').on('click', function () {
        layer.open({
            type: 2,
            title: '添加定价规则',
            area: ['550px', '500px'],
            content: '/admin/cmspro/domainmanager/price-rules/create',
            end: function () { table.reload('table'); }
        });
    });

    // 批量添加定价规则（词库）
    $('#batchAddBtn').on('click', function () {
        // 先加载主域名列表
        var allDomains = [];
        function fetchDomains(page) {
            $.get('/api/admin/cmspro/domainmanager/domains?limit=100&page=' + page, function (res) {
                if (res.code === 0 && res.data) {
                    var items = res.data.items || [];
                    allDomains = allDomains.concat(items);
                    if (items.length === 100 && res.data.pagination && page < res.data.pagination.last_page) {
                        fetchDomains(page + 1);
                    } else {
                        showBatchDialog(allDomains);
                    }
                } else {
                    layer.msg('加载主域名列表失败', { icon: 2 });
                }
            });
        }
        fetchDomains(1);
    });

    // 词库管理
    $('#libBtn').on('click', function () {
        layer.open({
            type: 2,
            title: '词库管理',
            area: ['800px', '600px'],
            content: '/admin/cmspro/domainmanager/word-library',
            end: function () { table.reload('table'); }
        });
    });

    function showBatchDialog(domains) {
        // 先加载词库分类
        $.get('/api/admin/cmspro/domainmanager/price-rules/word-library', function (res) {
            if (res.code !== 0 || !res.data || !res.data.categories) {
                layer.msg('加载词库失败', { icon: 2 });
                return;
            }
            var categories = res.data.categories;

            var html = '<form class="layui-form" lay-filter="batchForm" style="padding:15px 20px;">';

            // 主域名
            html += '<div class="layui-form-item"><label class="layui-form-label">主域名</label>';
            html += '<div class="layui-input-block"><select id="batch_domain_id" name="domain_id" lay-verify="required">';
            html += '<option value="">请选择主域名</option>';
            $.each(domains, function (i, d) {
                html += '<option value="' + d.id + '">' + d.domain + '</option>';
            });
            html += '</select></div></div>';

            // 词库分类
            html += '<div class="layui-form-item"><label class="layui-form-label">词库分类</label>';
            html += '<div class="layui-input-block">';
            html += '<div style="display:flex;flex-wrap:wrap;gap:6px;padding-top:6px;">';
            $.each(categories, function (i, cat) {
                html += '<input type="checkbox" name="categories" value="' + cat.id + '" title="' + cat.name + '（' + cat.count + '词）" lay-skin="primary">';
            });
            html += '</div></div></div>';

            // 价格
            html += '<div class="layui-form-item"><label class="layui-form-label">价格(元)</label>';
            html += '<div class="layui-input-block"><input type="number" id="batch_price" name="price" value="0" min="0" step="0.01" class="layui-input" style="width:150px;"></div></div>';

            // 类型
            html += '<div class="layui-form-item"><label class="layui-form-label">定价类型</label>';
            html += '<div class="layui-input-block"><select id="batch_price_type" name="price_type">';
            html += '<option value="premium">溢价</option>';
            html += '<option value="reserved">保留</option>';
            html += '</select></div></div>';

            // 定价名称
            html += '<div class="layui-form-item"><label class="layui-form-label">定价名称</label>';
            html += '<div class="layui-input-block"><input type="text" id="batch_name" name="name" placeholder="如：黄金词" class="layui-input" style="width:200px;"></div></div>';

            html += '<div class="layui-form-item" style="text-align:center;margin-top:10px;">';
            html += '<button type="button" class="layui-btn" id="batchSubmitBtn"><i class="layui-icon layui-icon-ok"></i> 开始批量添加</button>';
            html += '</div></form>';

            var index = layer.open({
                type: 1,
                title: '批量添加定价规则（词库）',
                area: ['600px', '480px'],
                shade: 0.3,
                content: html,
                success: function (layero) {
                    layui.form.render();
                }
            });

            // 批量提交（用事件委托避免绑定失效）
            $(document).off('click', '#batchSubmitBtn').on('click', '#batchSubmitBtn', function () {
                var domainId = $('#batch_domain_id').val();
                var price = $('#batch_price').val();
                var priceType = $('#batch_price_type').val();
                var name = $('#batch_name').val();
                var selectedCats = [];

                $('input[name="categories"]:checked').each(function () {
                    selectedCats.push($(this).val());
                });

                if (!domainId) { layer.msg('请选择主域名', { icon: 2 }); return; }
                if (selectedCats.length === 0) { layer.msg('请选择至少一个词库分类', { icon: 2 }); return; }

                var btn = $(this);
                btn.prop('disabled', true).text('添加中...');
                var loadIndex = layer.load(2);

                // 逐分类加载词并批量提交
                var allWords = [];
                var loadedCats = 0;

                selectedCats.forEach(function (catId) {
                    $.get('/api/admin/cmspro/domainmanager/price-rules/word-library?category=' + catId, function (r) {
                        loadedCats++;
                        if (r.code === 0 && r.data && r.data.words) {
                            allWords = allWords.concat(r.data.words);
                        }
                        if (loadedCats === selectedCats.length) {
                            // 去重
                            allWords = $.grep(allWords, function (w, i) { return allWords.indexOf(w) === i; });
                            doBatchSubmit(domainId, allWords, price, priceType, name, btn, loadIndex, index);
                        }
                    });
                });
            });
        });
    }

    function doBatchSubmit(domainId, words, price, priceType, name, btn, loadIndex, dialogIndex) {
        if (words.length === 0) {
            layer.close(loadIndex);
            layer.msg('选择的词库为空', { icon: 2 });
            btn.prop('disabled', false).text('开始批量添加');
            return;
        }

        if (words.length > 500) {
            words = words.slice(0, 500);
        }

        $.ajax({
            url: '/api/admin/cmspro/domainmanager/price-rules/batch',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify({
                domain_id: parseInt(domainId),
                words: words,
                price: parseFloat(price) || 0,
                price_type: priceType,
                name: name || (priceType === 'premium' ? '溢价词' : '保留词')
            }),
            success: function (res) {
                layer.close(loadIndex);
                btn.prop('disabled', false).text('开始批量添加');
                if (res.code === 0) {
                    layer.msg(res.message || '添加完成', { icon: 1, time: 1500 }, function () {
                        layer.close(dialogIndex);
                        table.reload('table');
                    });
                } else {
                    layer.msg(res.message || '添加失败', { icon: 2 });
                }
            },
            error: function () {
                layer.close(loadIndex);
                btn.prop('disabled', false).text('开始批量添加');
                layer.msg('请求失败', { icon: 2 });
            }
        });
    }

    // 工具条事件
    table.on('tool(table)', function (obj) {
        var data = obj.data;

        if (obj.event === 'edit') {
            layer.open({
                type: 2,
                title: '编辑定价规则',
                area: ['550px', '500px'],
                content: '/admin/cmspro/domainmanager/price-rules/' + data.id + '/edit',
                end: function () { table.reload('table'); }
            });
        } else if (obj.event === 'delete') {
            layer.confirm('确定删除定价规则【' + data.name + '】吗？', { icon: 3, title: '提示' }, function (index) {
                $.ajax({
                    url: '/api/admin/cmspro/domainmanager/price-rules/' + data.id,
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
