#!/bin/bash
# 定时任务插件打包脚本
# 用法: cd server && bash plugin/module_cronjob/pack.sh

set -e

PLUGIN_NAME="cronjob"
PLUGIN_DIR="$(cd "$(dirname "$0")" && pwd)"
SERVER_DIR="$(cd "$PLUGIN_DIR/../.." && pwd)"
WEB_DIR="$(cd "$SERVER_DIR/../web" && pwd)"
VERSION="1.0.0"
DIST_DIR="$SERVER_DIR/../plugins"
PKG_NAME="cronjob-${VERSION}.zip"

echo "=== 打包定时任务插件 v${VERSION} ==="

STAGE="/tmp/plugin_${PLUGIN_NAME}_pack"
rm -rf "$STAGE"
mkdir -p "$STAGE/backend" "$STAGE/frontend/views" "$STAGE/frontend/api"

# 1. 后端代码
cp -r "$PLUGIN_DIR"/* "$STAGE/backend/"
rm -f "$STAGE/backend/pack.sh"

# 2. 前端代码
if [ -d "$WEB_DIR/src/views/module_cronjob" ]; then
    cp -r "$WEB_DIR/src/views/module_cronjob"/* "$STAGE/frontend/views/"
    echo "  [OK] 前端页面已复制"
else
    echo "  [WARN] 前端页面目录不存在"
fi

if [ -d "$WEB_DIR/src/api/module_cronjob" ]; then
    cp -r "$WEB_DIR/src/api/module_cronjob"/* "$STAGE/frontend/api/"
    echo "  [OK] 前端API已复制"
else
    echo "  [WARN] 前端API目录不存在"
fi

# 3. plugin.json
cat > "$STAGE/plugin.json" << EOF
{
    "name": "cronjob",
    "title": "定时任务",
    "version": "${VERSION}",
    "description": "定时任务调度与节点管理，支持任务监控、执行日志、节点编排",
    "author": "thinkforge",
    "category": "business",
    "icon": "ri:timer-line",
    "sort": 70
}
EOF

# 4. README
cat > "$STAGE/README.md" << 'EOF'
# 定时任务插件

## 安装方式

1. 通过插件市场「上传插件」上传本 zip 包
2. 上传成功后点击「安装」按钮

## 功能

- 调度器监控：状态查询、启动/暂停/恢复/关闭、任务列表、控制台、同步
- 任务执行：暂停、恢复、立即运行、移除单个任务
- 执行日志：分页列表、详情查看、批量删除
- 节点管理：CRUD、批量状态切换、清理、立即执行
EOF

# 5. 打包
mkdir -p "$DIST_DIR"
cd "$STAGE"
zip -r "$DIST_DIR/$PKG_NAME" . -x "*.DS_Store" > /dev/null

# 6. SHA256
SHA256=$(shasum -a 256 "$DIST_DIR/$PKG_NAME" | awk '{print $1}')

echo ""
echo "=== 打包完成 ==="
echo "文件: $DIST_DIR/$PKG_NAME"
echo "大小: $(du -h "$DIST_DIR/$PKG_NAME" | awk '{print $1}')"
echo "SHA256: $SHA256"

rm -rf "$STAGE"
