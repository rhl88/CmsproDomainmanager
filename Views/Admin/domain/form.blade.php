<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@if(isset($domain))编辑主域名 @else添加主域名 @endif</title>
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
    <form class="layui-form" lay-filter="domainForm">
        <input type="hidden" id="id" name="id" value="{{ isset($domain) ? $domain->id : '' }}">

        <div class="layui-row">
            <div class="layui-col-md12">
                <div class="layui-card-body layui-row">
                    <div class="layui-col-md12">
                        <div class="layui-form-item">
                            <label class="layui-form-label">主域名</label>
                            <div class="layui-input-block">
                                <input type="text" id="domain" name="domain" lay-verify="required" placeholder="例如：bang.fan" class="layui-input" autocomplete="off" value="{{ isset($domain) ? $domain->domain : '' }}" {{ isset($domain) ? 'readonly style="background:#f2f2f2"' : '' }}>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">描述/备注</label>
                            <div class="layui-input-block">
                                <input type="text" id="description" name="description" placeholder="域名描述信息（对外展示）" class="layui-input" autocomplete="off" value="{{ isset($domain) ? $domain->description : '' }}">
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">维护备注</label>
                            <div class="layui-input-block">
                                <textarea id="remark" name="remark" placeholder="记录维护信息，如购买渠道、续费提醒、负责人等（最多 2000 字）" class="layui-textarea" style="height:80px;min-height:80px;">{{ isset($domain) ? $domain->remark : '' }}</textarea>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">DNS服务商</label>
                            <div class="layui-input-block">
                                <select id="dns_provider" name="dns_provider" lay-verify="required" {{ isset($domain) ? 'disabled' : '' }}>
                                    <option value="dnspod" {{ isset($domain) && $domain->dns_provider === 'dnspod' ? 'selected' : '' }}>DNSPod（腾讯云DNS）</option>
                                    <option value="desec" {{ isset($domain) && $domain->dns_provider === 'desec' ? 'selected' : '' }}>deSEC</option>
                                </select>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">默认费用(元)</label>
                            <div class="layui-input-block">
                                <input type="number" id="default_price" name="default_price" value="{{ isset($domain) ? $domain->default_price : '0' }}" min="0" step="0.01" class="layui-input">
                                <div class="layui-form-mid layui-word-aux">该主域名下子域名的默认注册费用，0为免费</div>
                            </div>
                        </div>
                        <div class="layui-form-item">
                            <label class="layui-form-label">最大子域名数</label>
                            <div class="layui-input-block">
                                <input type="number" id="max_subdomains" name="max_subdomains" placeholder="0为不限制" class="layui-input" autocomplete="off" value="{{ isset($domain) ? $domain->max_subdomains : '0' }}" min="0">
                            </div>
                        </div>
                        @if(isset($domain))
                        <div class="layui-form-item">
                            <label class="layui-form-label">状态</label>
                            <div class="layui-input-block">
                                <input type="checkbox" name="status" lay-filter="status" lay-skin="switch" lay-text="启用|禁用" value="1" {{ $domain->status == 1 ? 'checked' : '' }}>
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

        var editId = {{ isset($domain) ? $domain->id : 'null' }};
        var isEdit = editId !== null;

        // 提交
        form.on('submit(save)', function (data) {
            var field = data.field;
            // 处理开关
            field.status = field.status ? 1 : 0;

            // 如果DNS服务商被disabled（编辑），取原始值
            if (isEdit && $('#dns_provider').is(':disabled')) {
                field.dns_provider = '{{ isset($domain) ? $domain->dns_provider : 'dnspod' }}';
            }

            var url = isEdit ? '/api/admin/cmspro/domainmanager/domains/' + editId : '/api/admin/cmspro/domainmanager/domains';
            var method = isEdit ? 'PUT' : 'POST';

            $.ajax({
                url: url,
                type: method,
                dataType: 'json',
                contentType: 'application/json',
                data: JSON.stringify(field),
                success: function (res) {
                    if (res.code === 0) {
                        if (isEdit) {
                            layer.msg('编辑成功', { icon: 1, time: 1000 }, function () {
                                var index = parent.layer.getFrameIndex(window.name);
                                parent.layer.close(index);
                                parent.layui.table.reload('table');
                            });
                        } else {
                            // 添加成功 → 动态生成 DNS 修改提示
                            var nsServers = res.data && res.data.ns_servers_array ? res.data.ns_servers_array : [];
                            var nsHtml = '';
                            if (nsServers.length > 0) {
                                nsHtml = nsServers.map(function(ns) { return '<strong>' + ns + '</strong>'; }).join('<br>');
                            } else {
                                nsHtml = '<em>未能获取，请在域名管理列表中查看</em>';
                            }
                            layer.confirm('域名添加成功！请将域名的 DNS 服务器修改为：<br>' + nsHtml,
                                { icon: 1, title: '添加成功', btn: ['好的，关闭'] },
                            function (idx) {
                                layer.close(idx);
                                var index = parent.layer.getFrameIndex(window.name);
                                parent.layer.close(index);
                                parent.layui.table.reload('table');
                            });
                        }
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
