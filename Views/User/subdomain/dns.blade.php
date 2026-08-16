<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>DNS 管理 - {{ $subdomain->full_domain }}</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<body>
<div class="pear-container">
    {{-- 顶部信息卡 --}}
    <div class="layui-card">
        <div class="layui-card-body">
            <div style="display:flex;align-items:center;justify-content:space-between;">
                <div>
                    <span style="font-size:16px;font-weight:600;color:#333;">{{ $subdomain->full_domain }}</span>
                    <span style="margin-left:10px;font-size:12px;color:#999;">
                        主域名：{{ $subdomain->domain->domain ?? '-' }}
                    </span>
                </div>
                <div>
                    @if($isTestAccount)
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-warm" id="syncBtn">
                        <i class="layui-icon layui-icon-ok"></i> 同步到 DNS 服务商
                    </button>
                    @endif
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="addRecordBtn">
                        <i class="layui-icon layui-icon-add-1"></i> 添加 DNS 记录
                    </button>
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" onclick="window.location.href='/user/cmspro/domainmanager'">
                        <i class="layui-icon layui-icon-return"></i> 返回列表
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- DNS 记录表格卡 --}}
    <div class="layui-card">
        <div class="layui-card-body">
            <table id="dns-table" lay-filter="dns-table"></table>
        </div>
    </div>

    @verbatim
    <script type="text/html" id="recordTypeTpl">
        <span class="layui-badge {{# if(d.record_type === 'A' || d.record_type === 'AAAA'){ }}layui-bg-blue{{# } else if(d.record_type === 'CNAME'){ }}layui-bg-green{{# } else if(d.record_type === 'MX'){ }}layui-bg-orange{{# } else if(d.record_type === 'TXT'){ }}layui-bg-cyan{{# } else if(d.record_type === 'NS'){ }}layui-bg-purple{{# } else { }}layui-bg-gray{{# } }}">
            {{ d.record_type }}
        </span>
    </script>
    <script type="text/html" id="recordStatusTpl">
        {{# if(d.status === 1){ }}
        <span class="layui-badge layui-bg-green">启用</span>
        {{# } else { }}
        <span class="layui-badge layui-bg-gray">禁用</span>
        {{# } }}
    </script>
    <script type="text/html" id="dnsActionTpl">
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
    var subdomainId = {{ $subdomain->id }};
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

    // 渲染 DNS 记录表格
    function renderDnsTable() {
        table.render({
            elem: '#dns-table',
            url: '/api/user/cmspro/domainmanager/subdomains/' + subdomainId + '/dns-records',
            page: false,
            limit: 999,
            cols: [[
                { type: 'numbers', title: '序号' },
                { field: 'record_type', title: '记录类型', align: 'center', width: 100, templet: '#recordTypeTpl' },
                { field: 'name', title: '主机记录', align: 'left', width: 180 },
                { field: 'value', title: '记录值', align: 'left', minWidth: 200 },
                { field: 'ttl', title: 'TTL (秒)', align: 'center', width: 110 },
                { field: 'priority', title: '优先级', align: 'center', width: 90 },
                { field: 'status', title: '状态', align: 'center', width: 80, templet: '#recordStatusTpl' },
                { field: 'create_time', title: '创建时间', align: 'center', width: 170 },
                { title: '操作', width: 180, align: 'center', toolbar: '#dnsActionTpl', fixed: 'right' }
            ]],
            parseData: function (res) {
                return {
                    code: res.code === 0 ? 0 : 1,
                    msg: res.message || '',
                    count: res.data ? res.data.length : 0,
                    data: res.data || []
                };
            }
        });
    }
    renderDnsTable();

    // 添加 DNS 记录弹窗
    $('#addRecordBtn').on('click', function () {
        showDnsForm('添加 DNS 记录', null);
    });

    // 同步到 DNS 服务商
    $('#syncBtn').on('click', function () {
        var btn = $(this);
        btn.attr('disabled', true).html('<i class="layui-icon layui-icon-loading layui-anim layui-anim-rotate layui-anim-loop"></i> 同步中...');
        $.ajax({
            url: '/api/user/cmspro/domainmanager/subdomains/' + subdomainId + '/sync-dns',
            type: 'PUT',
            dataType: 'json',
            success: function (res) {
                if (res.code === 0) {
                    layer.msg(res.message || '同步成功', { icon: 1, time: 1000 }, function () {
                        table.reload('dns-table');
                    });
                } else {
                    layer.msg(res.message || '同步失败', { icon: 2 });
                }
            },
            error: function () { layer.msg('请求失败', { icon: 2 }); },
            complete: function () {
                btn.attr('disabled', false).html('<i class="layui-icon layui-icon-ok"></i> 同步到 DNS 服务商');
            }
        });
    });

    // 工具条事件（编辑/删除）
    table.on('tool(dns-table)', function (obj) {
        var data = obj.data;
        if (obj.event === 'edit') {
            showDnsForm('编辑 DNS 记录', data);
        } else if (obj.event === 'delete') {
            layer.confirm('确定删除该 DNS 记录吗？', { icon: 3, title: '提示' }, function (index) {
                $.ajax({
                    url: '/api/user/cmspro/domainmanager/subdomains/' + subdomainId + '/dns-records/' + data.id,
                    type: 'DELETE',
                    dataType: 'json',
                    success: function (res) {
                        if (res.code === 0) {
                            layer.msg(res.message || '删除成功', { icon: 1, time: 1000 }, function () {
                                table.reload('dns-table');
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

    // 通用 DNS 记录表单弹窗
    function showDnsForm(title, record) {
        var isEdit = !!record;
        var recordType = isEdit ? record.record_type : 'A';
        var nameVal = isEdit ? record.name : '';
        var valueVal = isEdit ? record.value : '';
        var ttlVal = isEdit ? record.ttl : 600;
        var priorityVal = isEdit ? (record.priority || '') : '';
        var statusVal = isEdit ? record.status : 1;

        var html = '<form class="layui-form" lay-filter="dnsRecordForm" style="padding:20px 30px 0 30px;">';
        html += '<div class="layui-form-item"><label class="layui-form-label">记录类型</label><div class="layui-input-block"><select name="record_type" lay-verify="required">';
        var types = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SRV', 'CAA'];
        $.each(types, function (i, t) {
            html += '<option value="' + t + '"' + (recordType === t ? ' selected' : '') + '>' + t + '</option>';
        });
        html += '</select></div></div>';
        html += '<div class="layui-form-item"><label class="layui-form-label">主机记录</label><div class="layui-input-block"><input type="text" name="name" lay-verify="required" value="' + nameVal + '" placeholder="如 www、@、*" class="layui-input" autocomplete="off"></div></div>';
        html += '<div class="layui-form-item"><label class="layui-form-label">记录值</label><div class="layui-input-block"><input type="text" name="value" lay-verify="required" value="' + valueVal + '" placeholder="IP 地址或目标域名" class="layui-input" autocomplete="off"></div></div>';
        html += '<div class="layui-form-item"><label class="layui-form-label">TTL</label><div class="layui-input-block"><input type="number" name="ttl" value="' + ttlVal + '" placeholder="60~86400" class="layui-input" autocomplete="off"></div></div>';
        html += '<div class="layui-form-item"><label class="layui-form-label">优先级</label><div class="layui-input-block"><input type="number" name="priority" value="' + priorityVal + '" placeholder="MX 记录必填" class="layui-input" autocomplete="off"></div></div>';
        if (isEdit) {
            html += '<div class="layui-form-item"><label class="layui-form-label">状态</label><div class="layui-input-block"><select name="status"><option value="1"' + (statusVal === 1 ? ' selected' : '') + '>启用</option><option value="0"' + (statusVal === 0 ? ' selected' : '') + '>禁用</option></select></div></div>';
        }
        html += '<div class="layui-form-item" style="text-align:center;padding-top:10px;">';
        html += '<button type="button" class="layui-btn" id="dnsFormSubmitBtn"><i class="layui-icon layui-icon-ok"></i> ' + (isEdit ? '保存修改' : '添加') + '</button>';
        html += '</div></form>';

        layer.open({
            type: 1,
            title: title,
            area: ['480px', isEdit ? '480px' : '430px'],
            shade: 0.3,
            content: html,
            success: function (layero) {
                form.render(null, 'dnsRecordForm');
            }
        });

        $(document).off('click', '#dnsFormSubmitBtn').on('click', '#dnsFormSubmitBtn', function () {
            // 弹窗中动态表单，直接通过 select/input 获取值
            var $form = $('.layui-form[lay-filter="dnsRecordForm"]');
            var formData = {
                record_type: $form.find('select[name="record_type"]').val() || '',
                name: $form.find('input[name="name"]').val() || '',
                value: $form.find('input[name="value"]').val() || '',
                ttl: $form.find('input[name="ttl"]').val() || '600',
                priority: $form.find('input[name="priority"]').val() || ''
            };
            if (isEdit) {
                formData.status = $form.find('select[name="status"]').val() || '1';
            }
            if (!formData.record_type || !formData.name || !formData.value) {
                layer.msg('请填写完整信息', { icon: 2 });
                return;
            }

            var url = '/api/user/cmspro/domainmanager/subdomains/' + subdomainId + '/dns-records';
            var method = isEdit ? 'PUT' : 'POST';
            if (isEdit) {
                url += '/' + record.id;
            }

            $.ajax({
                url: url,
                type: method,
                data: formData,
                dataType: 'json',
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg(res.message || (isEdit ? '更新成功' : '添加成功'), { icon: 1, time: 1000 }, function () {
                            layer.closeAll();
                            table.reload('dns-table');
                        });
                    } else {
                        layer.msg(res.message || (isEdit ? '更新失败' : '添加失败'), { icon: 2 });
                    }
                },
                error: function () { layer.msg('请求失败', { icon: 2 }); }
            });
        });
    }
});
</script>
</body>
</html>
