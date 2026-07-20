#!/bin/bash
# AI 智能助手插件打包脚本
set -e

PLUGIN_NAME="ai"
PLUGIN_DIR="$(cd "$(dirname "$0")" && pwd)"
SERVER_DIR="$(cd "$PLUGIN_DIR/../.." && pwd)"
WEB_DIR="$(cd "$SERVER_DIR/../web" && pwd)"
VERSION="1.0.0"
DIST_DIR="$SERVER_DIR/../plugins"
PKG_NAME="ai-${VERSION}.zip"

echo "=== 打包AI智能助手插件 v${VERSION} ==="

STAGE="/tmp/plugin_${PLUGIN_NAME}_pack"
rm -rf "$STAGE"
mkdir -p "$STAGE/backend" "$STAGE/frontend/views" "$STAGE/frontend/api"

cp -r "$PLUGIN_DIR"/* "$STAGE/backend/"
rm -f "$STAGE/backend/pack.sh"

cp -r "$WEB_DIR/src/views/module_ai"/* "$STAGE/frontend/views/"
cp -r "$WEB_DIR/src/api/module_ai"/* "$STAGE/frontend/api/"

cat > "$STAGE/plugin.json" << EOF
{
    "name": "ai",
    "title": "AI 智能助手",
    "version": "${VERSION}",
    "description": "集成AI对话助手，支持智能问答、会话管理和模型配置",
    "author": "thinkforge",
    "category": "ai",
    "icon": "ri:chat-3-line",
    "sort": 40
}
EOF

cat > "$STAGE/README.md" << 'EOF'
# AI 智能助手插件

## 安装方式
1. 通过插件市场「上传插件」上传本 zip 包
2. 点击「安装」按钮

## 功能
- AI 对话（WebSocket 流式响应）
- 会话管理（创建/重命名/删除）
- 模型配置（OpenAI/DeepSeek/通义千问等）
- 会话记忆管理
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
