# 数据库说明

## 文件清单

| 文件 | 内容 | 必须 |
|---|---|---|
| `schema.sql` | 核心表结构 | 是 |
| `seed.sql` | 种子数据（5租户/4套餐/用户/角色/菜单/插件） | 是 |

## 快速部署

```bash
mysql -u root -p -e "CREATE DATABASE thinkforge_saas DEFAULT CHARACTER SET utf8mb4;"
mysql -u root -p thinkforge_saas < schema.sql
mysql -u root -p thinkforge_saas < seed.sql
```

## 多租户种子数据

| 租户 | code | 套餐 |
|---|---|---|
| 平台租户 | system | - |
| 测试租户 | test | 标准版 |
| 星辰科技 | STAR | 标准版 |
| 创新工坊 | INNO | 基础版 |

套餐：基础版(basic) / 标准版(standard) / 专业版(pro) / 企业版(enterprise)
