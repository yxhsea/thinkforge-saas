#!/bin/bash
# 接口管理(Swagger)插件打包脚本
set -e

PLUGIN_NAME="swagger"
PLUGIN_DIR="$(cd "$(dirname "$0")" && pwd)"
SERVER_DIR="$(cd "$PLUGIN_DIR/../.." && pwd)"
WEB_DIR="$(cd "$SERVER_DIR/../web" && pwd)"
VERSION="1.0.0"
DIST_DIR="$SERVER_DIR/../plugins"
PKG_NAME="swagger-${VERSION}.zip"

echo "=== 打包接口管理插件 v${VERSION} ==="

STAGE="/tmp/plugin_${PLUGIN_NAME}_pack"
rm -rf "$STAGE"
mkdir -p "$STAGE/backend" "$STAGE/frontend/views" "$STAGE/frontend/api"

cp -r "$PLUGIN_DIR"/* "$STAGE/backend/"
rm -f "$STAGE/backend/pack.sh"

cp -r "$WEB_DIR/src/views/module_swagger"/* "$STAGE/frontend/views/"

cat > "$STAGE/plugin.json" << EOF
{
    "name": "swagger",
    "title": "接口管理",
    "version": "${VERSION}",
    "description": "Swagger/Redoc API 文档管理，支持在线接口查看和测试",
    "author": "thinkforge",
    "category": "devtools",
    "icon": "ri:file-text-line",
    "sort": 30
}
EOF

cat > "$STAGE/README.md" << 'EOF'
# 接口管理插件

## 安装方式
1. 通过插件市场「上传插件」上传本 zip 包
2. 点击「安装」按钮

## 功能
- Swagger UI 在线接口文档
- Redoc 美观版接口文档
- OpenAPI 3.0 规范
EOF

mkdir -p "$DIST_DIR"
cd "$STAGE"
zip -r "$DIST_DIR/$PKG_NAME" . -x "*.DS_Store" > /dev/null

SHA256=$(shasum -a 256 "$DIST_DIR/$PKG_NAME" | awk '{print $1}')
echo ""
echo "=== 打包完成 ==="
echo "文件: $DIST_DIR/$PKG_NAME"
echo "大小: $(du -h "$DIST_DIR/$PKG_NAME" | awk '{print $1}')"
echo "SHA256: $SHA256"
rm -rf "$STAGE"
