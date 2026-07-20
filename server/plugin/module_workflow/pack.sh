#!/bin/bash
# 工作流引擎插件打包脚本
# 用法: cd server && bash plugin/module_workflow/pack.sh

set -e

PLUGIN_NAME="workflow"
PLUGIN_DIR="$(cd "$(dirname "$0")" && pwd)"
SERVER_DIR="$(cd "$PLUGIN_DIR/../.." && pwd)"
WEB_DIR="$(cd "$SERVER_DIR/../web" && pwd)"
VERSION="1.0.0"
DIST_DIR="$SERVER_DIR/../plugins"
PKG_NAME="workflow-${VERSION}.zip"

echo "=== 打包工作流引擎插件 v${VERSION} ==="

STAGE="/tmp/plugin_${PLUGIN_NAME}_pack"
rm -rf "$STAGE"
mkdir -p "$STAGE/backend" "$STAGE/frontend/views" "$STAGE/frontend/api"

# 1. 后端代码
cp -r "$PLUGIN_DIR"/* "$STAGE/backend/"
rm -f "$STAGE/backend/pack.sh"

# 2. 前端代码
if [ -d "$WEB_DIR/src/views/module_workflow" ]; then
    cp -r "$WEB_DIR/src/views/module_workflow"/* "$STAGE/frontend/views/"
    echo "  [OK] 前端页面已复制"
else
    echo "  [WARN] 前端页面目录不存在"
fi

if [ -d "$WEB_DIR/src/api/module_workflow" ]; then
    cp -r "$WEB_DIR/src/api/module_workflow"/* "$STAGE/frontend/api/"
    echo "  [OK] 前端API已复制"
else
    echo "  [WARN] 前端API目录不存在"
fi

# 3. plugin.json
cat > "$STAGE/plugin.json" << EOF
{
    "name": "workflow",
    "title": "工作流引擎",
    "version": "${VERSION}",
    "description": "可视化工作流设计器，支持拖拽编排、节点类型管理和流程发布",
    "author": "thinkforge",
    "category": "business",
    "icon": "ri:flow-chart",
    "sort": 60
}
EOF

# 4. README
cat > "$STAGE/README.md" << 'EOF'
# 工作流引擎插件

## 安装方式

1. 通过插件市场「上传插件」上传本 zip 包
2. 上传成功后点击「安装」按钮

## 功能

- 可视化工作流设计器（Vue Flow）
- 流程编排：创建、编辑、发布、执行工作流
- 节点类型管理：trigger/action/condition/control 分类
- 支持自定义节点 handler 代码块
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
