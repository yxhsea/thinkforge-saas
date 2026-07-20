#!/bin/bash
# 系统监控插件打包脚本
# 用法: cd server && bash plugin/module_monitor/pack.sh

set -e

PLUGIN_NAME="monitor"
PLUGIN_DIR="$(cd "$(dirname "$0")" && pwd)"
SERVER_DIR="$(cd "$PLUGIN_DIR/../.." && pwd)"
WEB_DIR="$(cd "$SERVER_DIR/../web" && pwd)"
VERSION="1.0.0"
DIST_DIR="$SERVER_DIR/../plugins"
PKG_NAME="monitor-${VERSION}.zip"

echo "=== 打包系统监控插件 v${VERSION} ==="

STAGE="/tmp/plugin_${PLUGIN_NAME}_pack"
rm -rf "$STAGE"
mkdir -p "$STAGE/backend" "$STAGE/frontend/views" "$STAGE/frontend/api"

# 1. 后端代码
cp -r "$PLUGIN_DIR"/* "$STAGE/backend/"
rm -f "$STAGE/backend/pack.sh"

# 2. 前端代码
if [ -d "$WEB_DIR/src/views/module_monitor" ]; then
    cp -r "$WEB_DIR/src/views/module_monitor"/* "$STAGE/frontend/views/"
    echo "  [OK] 前端页面已复制"
else
    echo "  [WARN] 前端页面目录不存在"
fi

if [ -d "$WEB_DIR/src/api/module_monitor" ]; then
    cp -r "$WEB_DIR/src/api/module_monitor"/* "$STAGE/frontend/api/"
    echo "  [OK] 前端API已复制"
fi

# 3. plugin.json
cat > "$STAGE/plugin.json" << EOF
{
    "name": "monitor",
    "title": "系统监控",
    "version": "${VERSION}",
    "description": "服务器监控、在线用户管理、缓存监控、文件管理",
    "author": "thinkforge",
    "category": "monitor",
    "icon": "ri:pulse-line",
    "sort": 50
}
EOF

# 4. README
cat > "$STAGE/README.md" << 'EOF'
# 系统监控插件

## 安装方式

1. 通过插件市场「上传插件」上传本 zip 包
2. 上传成功后点击「安装」按钮

## 功能

- 服务器监控：CPU/内存/磁盘/系统信息
- 在线用户：查看/强制下线
- 缓存监控：Redis INFO/键值管理/清除
- 文件管理：上传/下载/移动/复制/重命名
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
