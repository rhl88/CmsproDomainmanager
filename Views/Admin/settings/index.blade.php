<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>应用设置 - 子域名管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">
            <i class="fa fa-cog"></i> 应用设置
        </div>
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="settingsForm" id="settingsForm">
                {{-- 访问设置 --}}
                <div class="layui-collapse" lay-filter="settingsCollapse">
                    <div class="layui-colla-item">
                        <h2 class="layui-colla-title">访问设置（前端页面访问方式）</h2>
                        <div class="layui-colla-content layui-show">
                            <div class="layui-form-item" style="margin-top:15px;">
                                <label class="layui-form-label">访问模式</label>
                                <div class="layui-input-block">
                                    <select id="access_mode" name="access_mode" lay-filter="access_mode" lay-verify="required">
                                        <option value="path">路径前缀（默认）</option>
                                        <option value="domain">子域名绑定</option>
                                    </select>
                                    <div class="layui-form-mid layui-word-aux">选择前端页面的访问方式，子域名模式需配合 DNS 解析和 SESSION_DOMAIN 配置使用</div>
                                </div>
                            </div>

                            <div class="layui-form-item" id="access_path_row">
                                <label class="layui-form-label">路径前缀</label>
                                <div class="layui-input-block">
                                    <input type="text" id="access_path" name="access_path" placeholder="domain" class="layui-input" style="width:200px;display:inline-block;" autocomplete="off">
                                    <span style="line-height:38px;margin-left:5px;color:#666;">访问 URL 示例：<code id="path_example">/domain/</code></span>
                                    <div class="layui-form-mid layui-word-aux">路径前缀模式下生效，默认为 domain，即通过 /domain/ 访问应用首页</div>
                                </div>
                            </div>

                            <div class="layui-form-item" id="access_domain_row" style="display:none;">
                                <label class="layui-form-label">绑定域名</label>
                                <div class="layui-input-block">
                                    <input type="text" id="access_domain" name="access_domain" placeholder="如 domain.example.com,dm.example.com" class="layui-input" autocomplete="off">
                                    <div class="layui-form-mid layui-word-aux">
                                        子域名模式下生效，支持多域名绑定，以英文逗号分隔。<br>
                                        部署前置条件：① DNS 中添加子域名解析；② Web 服务器配置虚拟主机指向 public/index.php；③ 在 .env 中设置 <code>SESSION_DOMAIN=.example.com</code>（共享登录状态）
                                    </div>
                                </div>
                            </div>

                            <div class="layui-form-item">
                                <div class="layui-input-block">
                                    <blockquote class="layui-elem-quote layui-quote-nm" style="margin:0;padding:10px 15px;font-size:13px;color:#666;">
                                        <b>说明</b><br>
                                        · 路径前缀模式：通过 <code>主域名/路径前缀/</code> 访问，例如 <code>example.com/domain/</code><br>
                                        · 子域名模式：通过 <code>绑定域名/</code> 访问，例如 <code>domain.example.com/</code>，子域名上仅可访问本应用页面，其他路径（如 /admin、/user）会返回 404<br>
                                        · 切换访问模式后系统会自动清除路由缓存，无需手动操作
                                    </blockquote>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- DNS服务商配置 --}}
                    <div class="layui-colla-item">
                        <h2 class="layui-colla-title">DNS服务商配置</h2>
                        <div class="layui-colla-content layui-show">
                            <div class="layui-form-item" style="margin-top:15px;">
                                <label class="layui-form-label">默认服务商</label>
                                <div class="layui-input-block">
                                    <select id="dns_provider_type" name="dns_provider_type" lay-verify="required">
                                        <option value="dnspod">DNSPod（腾讯云DNS）</option>
                                        <option value="desec">deSEC</option>
                                    </select>
                                    <div class="layui-form-mid layui-word-aux">系统默认DNS服务商；每个主域名可在域名管理中单独指定服务商，两个服务商的凭据可同时配置并存</div>
                                </div>
                            </div>
                            <fieldset class="layui-elem-field layui-field-title" style="margin-top:20px;">
                                <legend>DNSPod（腾讯云DNS）</legend>
                            </fieldset>
                            <div class="layui-form-item">
                                <label class="layui-form-label">SecretId</label>
                                <div class="layui-input-block">
                                    <input type="text" id="dnspod_secret_id" name="dnspod_secret_id" placeholder="请输入 SecretId" class="layui-input" autocomplete="off">
                                    <div class="layui-form-mid layui-word-aux">DNSPod API v3.0 SecretId，在 <a href="https://console.cloud.tencent.com/capi" target="_blank">腾讯云 API 密钥</a> 页面获取</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">SecretKey</label>
                                <div class="layui-input-block">
                                    <input type="text" id="dnspod_secret_key" name="dnspod_secret_key" placeholder="请输入 SecretKey" class="layui-input" autocomplete="off">
                                    <div class="layui-form-mid layui-word-aux">DNSPod API v3.0 SecretKey，请妥善保管</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <div class="layui-input-block">
                                    <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="testDnspodBtn"><i class="fa fa-plug"></i> 测试DNSPod连接</button>
                                </div>
                            </div>
                            <fieldset class="layui-elem-field layui-field-title" style="margin-top:20px;">
                                <legend>deSEC</legend>
                            </fieldset>
                            <div class="layui-form-item">
                                <label class="layui-form-label">API Token</label>
                                <div class="layui-input-block">
                                    <input type="text" id="desec_token" name="desec_token" placeholder="请输入 deSEC API Token" class="layui-input" autocomplete="off">
                                    <div class="layui-form-mid layui-word-aux">deSEC API Token，在 <a href="https://desec.io/tokens" target="_blank">deSEC Token 管理</a> 页面创建；必须勾选「Manage tokens」权限，否则无法为用户自助签发受限令牌</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <div class="layui-input-block">
                                    <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="testDesecBtn"><i class="fa fa-plug"></i> 测试deSEC连接</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="layui-colla-item">
                        <h2 class="layui-colla-title">域名申请设置</h2>
                        <div class="layui-colla-content layui-show">
                            <div class="layui-form-item" style="margin-top:15px;">
                                <label class="layui-form-label">需要审核</label>
                                <div class="layui-input-block">
                                    <input type="checkbox" id="apply_need_review" name="apply_need_review" lay-skin="switch" lay-text="开启|关闭" value="1">
                                    <div class="layui-form-mid layui-word-aux">开启后用户申请子域名需要管理员审核才能开通</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">默认费用(元)</label>
                                <div class="layui-input-block">
                                    <input type="number" id="default_price" name="default_price" value="0" min="0" step="0.01" class="layui-input" style="width:200px;">
                                    <div class="layui-form-mid layui-word-aux">子域名默认注册费用，0为免费</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">最大域名数</label>
                                <div class="layui-input-block">
                                    <input type="number" id="apply_max_domains" name="apply_max_domains" value="50" min="1" class="layui-input" style="width:200px;">
                                    <div class="layui-form-mid layui-word-aux">单个用户最多可申请的子域名数量</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">注册年限</label>
                                <div class="layui-input-block">
                                    <input type="number" id="free_max_years" name="free_max_years" value="10" min="1" max="30" class="layui-input" style="width:200px;display:inline-block;">
                                    <div class="layui-form-mid layui-word-aux">免费域名注册时可选的最大年限</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">续期年限</label>
                                <div class="layui-input-block">
                                    <input type="number" id="free_renew_max_years" name="free_renew_max_years" value="10" min="1" max="30" class="layui-input" style="width:200px;display:inline-block;">
                                    <div class="layui-form-mid layui-word-aux">免费域名续期时可选的最大年限</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="layui-colla-item">
                        <h2 class="layui-colla-title">到期回收设置</h2>
                        <div class="layui-colla-content layui-show">
                            <div class="layui-form-item" style="margin-top:15px;">
                                <label class="layui-form-label">回收宽限期</label>
                                <div class="layui-input-block">
                                    <input type="number" id="expire_grace_days" name="expire_grace_days" value="30" min="0" class="layui-input" style="width:200px;display:inline-block;">
                                    <span style="line-height:38px;margin-left:5px;">天</span>
                                    <div class="layui-form-mid layui-word-aux">域名到期暂停后，超过此天数将自动回收并释放域名，0表示到期即回收</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">到期提醒天数</label>
                                <div class="layui-input-block">
                                    <input type="number" id="expire_remind_days" name="expire_remind_days" value="7" min="1" class="layui-input" style="width:200px;display:inline-block;">
                                    <span style="line-height:38px;margin-left:5px;">天</span>
                                    <div class="layui-form-mid layui-word-aux">域名到期前多少天开始提醒用户续期</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="layui-colla-item">
                        <h2 class="layui-colla-title">定时任务配置</h2>
                        <div class="layui-colla-content layui-show">
                            <div class="layui-form-item" style="margin-top:15px;">
                                <label class="layui-form-label">到期检查任务</label>
                                <div class="layui-input-block">
                                    <div style="margin-bottom:10px;line-height:1.8;color:#666;">
                                        系统提供 <code>domainmanager:expire-check</code> 命令，每日凌晨2点自动执行以下操作：<br>
                                        1. 暂停已到期的子域名（状态改为已禁用，DNS解析暂停）<br>
                                        2. 回收宽限期满的子域名（状态改为已回收，DNS记录清除，域名释放）<br>
                                        3. 统计即将到期的子域名
                                    </div>
                                    <div id="taskPushArea">
                                        {{-- 由JS动态渲染 --}}
                                    </div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <div class="layui-input-block">
                                    <blockquote class="layui-elem-quote" style="margin:0;padding:10px 15px;font-size:13px;">
                                        <b>方式一：推送到任务管理应用（推荐）</b><br>
                                        通过「任务管理」应用可视化管理定时任务，支持查看执行日志、手动触发等。<br>
                                        点击下方按钮将到期检查任务推送到任务管理应用，推送后可在「系统维护 → 任务列表」中管理。
                                    </blockquote>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <div class="layui-input-block">
                                    <blockquote class="layui-elem-quote layui-quote-nm" style="margin:0;padding:10px 15px;font-size:13px;">
                                        <b>方式二：服务器Crontab配置</b><br>
                                        在服务器Crontab中添加：<code>0 2 * * * cd /path/to/project && php artisan domainmanager:expire-check</code><br>
                                        或配置 <code>php artisan schedule:run</code> 每分钟执行，系统将按调度自动运行。
                                    </blockquote>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="layui-form-item" style="margin-top:20px;text-align:center;">
                    <button type="submit" class="layui-btn layui-btn-normal" lay-submit lay-filter="saveSettings">
                        <i class="layui-icon layui-icon-ok"></i> 保存设置
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;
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

    // 加载配置
    $.get('/api/admin/cmspro/domainmanager/settings', function (res) {
        if (res.code === 0 && res.data) {
            var cfg = res.data;
            // 先填充值
            $('#access_mode').val(cfg.access_mode || 'path');
            $('#access_domain').val(cfg.access_domain || '');
            $('#access_path').val(cfg.access_path || 'domain');
            $('#dns_provider_type').val(cfg.dns_provider_type || 'dnspod');
            $('#dnspod_secret_id').val(cfg.dnspod_secret_id || '');
            $('#dnspod_secret_key').val(cfg.dnspod_secret_key || '');
            $('#desec_token').val(cfg.desec_token || '');
            $('#default_price').val(cfg.default_price || 0);
            $('#apply_max_domains').val(cfg.apply_max_domains || 50);
            $('#free_max_years').val(cfg.free_max_years || 10);
            $('#free_renew_max_years').val(cfg.free_renew_max_years || 10);
            $('#expire_grace_days').val(cfg.expire_grace_days || 30);
            $('#expire_remind_days').val(cfg.expire_remind_days || 7);

            // 处理开关
            if (cfg.apply_need_review == '1' || cfg.apply_need_review === true) {
                $('#apply_need_review').prop('checked', true);
            }

            // 根据访问模式切换显示
            toggleAccessMode(cfg.access_mode || 'path');

            // 渲染定时任务推送按钮
            renderTaskPushArea(cfg);

            form.render();
        }
    });

    // 访问模式切换联动
    function toggleAccessMode(mode) {
        if (mode === 'domain') {
            $('#access_path_row').hide();
            $('#access_domain_row').show();
        } else {
            $('#access_path_row').show();
            $('#access_domain_row').hide();
        }
        updatePathExample();
    }

    // 更新路径示例
    function updatePathExample() {
        var p = $('#access_path').val() || 'domain';
        p = p.replace(/^\/+|\/+$/g, '');
        if (!p) p = 'domain';
        $('#path_example').text('/' + p + '/');
    }

    // 监听访问模式切换
    form.on('select(access_mode)', function (data) {
        toggleAccessMode(data.value);
    });

    // 监听路径前缀输入，实时更新示例
    $(document).on('input', '#access_path', function () {
        updatePathExample();
    });

    // 渲染定时任务推送区域
    function renderTaskPushArea(cfg) {
        var area = $('#taskPushArea');
        if (cfg.expire_task_pushed) {
            // 已推送
            area.html('<span class="layui-badge layui-bg-green" style="padding:5px 15px;font-size:13px;"><i class="fa fa-check"></i> 已推送到任务管理</span>');
        } else if (cfg.taskmgr_installed) {
            // 任务管理已安装，显示推送按钮
            area.html('<button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="pushTaskBtn"><i class="fa fa-paper-plane"></i> 推送到任务管理</button>');
            $('#pushTaskBtn').on('click', function () {
                layer.confirm('确认将到期检查任务推送到「任务管理」应用？', { icon: 3, title: '推送确认' }, function (index) {
                    layer.close(index);
                    $.ajax({
                        url: '/api/admin/cmspro/domainmanager/settings/push-expire-task',
                        type: 'POST',
                        dataType: 'json',
                        success: function (res) {
                            if (res.code === 0) {
                                layer.msg('推送成功', { icon: 1 });
                                // 刷新状态
                                $.get('/api/admin/cmspro/domainmanager/settings', function (res2) {
                                    if (res2.code === 0 && res2.data) {
                                        renderTaskPushArea(res2.data);
                                    }
                                });
                            } else {
                                layer.msg(res.message || '推送失败', { icon: 2 });
                            }
                        },
                        error: function () { layer.msg('请求失败', { icon: 2 }); }
                    });
                });
            });
        } else {
            // 任务管理未安装
            area.html('<span class="layui-badge layui-bg-gray" style="padding:5px 15px;font-size:13px;">任务管理应用未安装</span> <a href="/admin/apps" style="color:#1e9fff;margin-left:10px;">前往安装 &rarr;</a>');
        }
    }

    // 保存设置
    form.on('submit(saveSettings)', function (data) {
        var field = data.field;
        field.apply_need_review = field.apply_need_review ? '1' : '0';

        $.ajax({
            url: '/api/admin/cmspro/domainmanager/settings',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(field),
            success: function (res) {
                if (res.code === 0) {
                    layer.msg('设置保存成功', { icon: 1, time: 1500 });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2 });
                }
            },
            error: function () { layer.msg('请求失败', { icon: 2 }); }
        });
        return false;
    });

    // 测试 DNS 服务商连接（按类型分别测试已保存的凭据）
    function testDnsConnection(providerType) {
        $.ajax({
            url: '/api/admin/cmspro/domainmanager/settings/test-connection',
            type: 'POST',
            data: { dns_provider_type: providerType },
            dataType: 'json',
            success: function (res) {
                if (res.code === 0) {
                    layer.msg('连接成功', { icon: 1 });
                } else {
                    layer.msg(res.message || '连接失败', { icon: 2 });
                }
            },
            error: function () { layer.msg('请求失败', { icon: 2 }); }
        });
    }

    $('#testDnspodBtn').on('click', function () {
        testDnsConnection('dnspod');
    });

    $('#testDesecBtn').on('click', function () {
        testDnsConnection('desec');
    });
});
</script>
</body>
</html>
