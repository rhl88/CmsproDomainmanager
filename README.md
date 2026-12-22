# 子域名管理 应用文档

> 应用ID：`cmspro.domainmanager` | 文档版本：1.0.0 | 应用版本：1.4.0 | 依赖：PHP ≥ 8.3, CmsPro ≥ 5.0.0

- 官方地址：https://www.cmspro.cn/apps/cmspro.domainmanager
- 本应用子域名管理，基于 CMSPRO 运行，请先安装 [CMSPRO](https://www.cmspro.cn/help/2)

## 1. 应用概述

子域名管理系统：主域名管理、子域名申请、DNS解析管理、Whois查询，支持DNSPod、deSEC 等多DNS服务商API对接

## 2. 目录结构

```
CmsproDomainmanager/
├── Commands/                     # 应用目录
├── Config/                       # 默认配置值
├── Controllers/                  # 控制器
├── doc/                          # 应用文档
├── Migrations/                   # 应用表迁移
├── Models/                       # 数据模型
├── Routes/                       # 路由（admin / home / user / 各 API）
├── Services/                     # 业务层
├── Tests/                        # 应用功能测试
├── Views/                        # 视图
├── .exportignore                 # 应用文件
├── helpers.php                   # 辅助函数
├── Hooks.php                     # 钩子注册
├── icon.svg                      # 应用图标
├── Install.php                   # 安装/卸载/升级逻辑
├── manifest.json                 # 应用元数据唯一声明源
└── ServiceProvider.php           # 路由/视图等注册
```

## 3. 应用文档

| 文档 | 说明 |
|------|------|
| [CmsPro-子域名管理-使用指南.md](doc/CmsPro-子域名管理-使用指南.md) | 应用文档 |
| [CmsPro-子域名管理-特性清单.md](doc/CmsPro-子域名管理-特性清单.md) | 应用文档 |
| [CmsPro-子域名管理应用扩展指南.md](doc/CmsPro-子域名管理应用扩展指南.md) | 应用文档 |
| [CmsPro-子域名管理-用户自助Token-设计方案.md](doc/CmsPro-子域名管理-用户自助Token-设计方案.md) | 应用文档 |
| [CmsPro-子域名管理-用户自助Token-实现计划.md](doc/CmsPro-子域名管理-用户自助Token-实现计划.md) | 应用文档 |