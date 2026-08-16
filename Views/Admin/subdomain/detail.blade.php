<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>子域名详情</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; overflow: hidden; }
        *, *::before, *::after { box-sizing: border-box; }
        .detail-section { margin-bottom: 15px; }
        .detail-section h3 { font-size: 14px; font-weight: 600; color: #333; padding: 8px 0; border-bottom: 1px solid #eee; margin-bottom: 10px; }
        .detail-item { display: flex; padding: 6px 0; font-size: 13px; }
        .detail-item .label { width: 120px; color: #999; flex-shrink: 0; }
        .detail-item .value { color: #333; flex: 1; word-break: break-all; }
        .bottom { height: 52px; background: #fff; border-top: 1px solid #e6e6e6; text-align: right; }
        .bottom .button-container { display: inline-block; line-height: 52px; padding-right: 15px; }
        .bottom .button-container button { margin-left: 10px; }
    </style>
</head>
<body>
<div class="layui-row" style="height: calc(100vh - 52px); overflow-y: auto; padding: 15px;">

    {{-- 基本信息区块 --}}
    <div class="detail-section">
        <h3>基本信息</h3>
        <div class="detail-item">
            <div class="label">ID</div>
            <div class="value">{{ $subdomain->id }}</div>
        </div>
        <div class="detail-item">
            <div class="label">完整域名</div>
            <div class="value">{{ $subdomain->full_domain }}</div>
        </div>
        <div class="detail-item">
            <div class="label">所属主域名</div>
            <div class="value">{{ $subdomain->domain->domain ?? '-' }}</div>
        </div>
        <div class="detail-item">
            <div class="label">前缀</div>
            <div class="value">{{ $subdomain->prefix }}</div>
        </div>
        <div class="detail-item">
            <div class="label">状态</div>
            <div class="value">
                @if($subdomain->status === 0)
                    <span class="layui-badge layui-bg-blue">待审核</span>
                @elseif($subdomain->status === 1)
                    <span class="layui-badge layui-bg-green">已开通</span>
                @elseif($subdomain->status === 2)
                    <span class="layui-badge layui-bg-orange">已禁用</span>
                @elseif($subdomain->status === 3)
                    <span class="layui-badge layui-bg-black">已回收</span>
                @endif
            </div>
        </div>
        <div class="detail-item">
            <div class="label">价格</div>
            <div class="value">
                {{ $subdomain->price > 0 ? '¥' . number_format($subdomain->price, 2) : '免费' }}
                @if($subdomain->is_premium === 1)
                    <span class="layui-badge layui-bg-orange">溢价</span>
                @endif
            </div>
        </div>
        <div class="detail-item">
            <div class="label">用户</div>
            <div class="value">{{ $subdomain->user->username ?? $subdomain->user_id ?? '无' }}</div>
        </div>
    </div>

    {{-- DNS信息区块 --}}
    <div class="detail-section">
        <h3>DNS信息</h3>
        <div class="detail-item">
            <div class="label">DNS服务商域名ID</div>
            <div class="value">{{ $subdomain->dns_provider_domain_id ?? '未同步' }}</div>
        </div>
        <div class="detail-item">
            <div class="label">DNS状态</div>
            <div class="value">
                @if(in_array($subdomain->dns_provider_status, ['ENABLE', 'NORMAL', 'OK']))
                    <span class="layui-badge layui-bg-green">{{ $subdomain->dns_provider_status }}</span>
                @elseif(in_array($subdomain->dns_provider_status, ['DISABLE', 'PAUSE']))
                    <span class="layui-badge layui-bg-gray">{{ $subdomain->dns_provider_status }}</span>
                @else
                    <span class="layui-badge layui-bg-blue">{{ $subdomain->dns_provider_status ?? '未知' }}</span>
                @endif
            </div>
        </div>
    </div>

    {{-- DNS记录列表区块 --}}
    <div class="detail-section">
        <h3>DNS解析记录（{{ $subdomain->dnsRecords->count() }} 条）</h3>
        @if($subdomain->dnsRecords->isEmpty())
            <div style="padding: 10px 0; color: #999; text-align: center;">暂无DNS记录</div>
        @else
            <table class="layui-table" style="margin: 0;">
                <thead>
                    <tr>
                        <th style="width: 60px;">ID</th>
                        <th>类型</th>
                        <th>主机记录</th>
                        <th>记录值</th>
                        <th style="width: 80px;">TTL</th>
                        <th style="width: 70px;">优先级</th>
                        <th style="width: 70px;">状态</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($subdomain->dnsRecords as $record)
                        <tr>
                            <td>{{ $record->id }}</td>
                            <td><span class="layui-badge layui-bg-gray">{{ $record->record_type }}</span></td>
                            <td>{{ $record->name }}</td>
                            <td style="word-break: break-all;">{{ $record->value }}</td>
                            <td>{{ $record->ttl }}</td>
                            <td>{{ $record->priority ?? '-' }}</td>
                            <td>
                                @if($record->status === 1)
                                    <span class="layui-badge layui-bg-green">启用</span>
                                @else
                                    <span class="layui-badge layui-bg-gray">禁用</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- 时间信息区块 --}}
    <div class="detail-section">
        <h3>时间信息</h3>
        <div class="detail-item">
            <div class="label">创建时间</div>
            <div class="value">{{ $subdomain->create_time?->format('Y-m-d H:i:s') ?? '-' }}</div>
        </div>
        <div class="detail-item">
            <div class="label">更新时间</div>
            <div class="value">{{ $subdomain->update_time?->format('Y-m-d H:i:s') ?? '-' }}</div>
        </div>
        <div class="detail-item">
            <div class="label">过期时间</div>
            <div class="value">{{ $subdomain->expired_at?->format('Y-m-d H:i:s') ?? '永久' }}</div>
        </div>
    </div>

</div>

{{-- 固定底部按钮栏 --}}
<div class="bottom">
    <div class="button-container">
        <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="closeBtn">关闭</button>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['layer'], function () {
    var layer = layui.layer;
    document.getElementById('closeBtn').addEventListener('click', function () {
        var index = parent.layer.getFrameIndex(window.name);
        parent.layer.close(index);
    });
});
</script>
</body>
</html>
