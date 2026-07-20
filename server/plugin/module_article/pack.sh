#!/bin/bash
# 文章管理插件打包脚本
# 用法: cd server && bash plugin/module_article/pack.sh

set -e

PLUGIN_NAME="article"
PLUGIN_DIR="$(cd "$(dirname "$0")" && pwd)"
SERVER_DIR="$(cd "$PLUGIN_DIR/../.." && pwd)"
WEB_DIR="$(cd "$SERVER_DIR/../web" && pwd)"
VERSION="1.0.0"
DIST_DIR="$SERVER_DIR/../plugins"
PKG_NAME="article-${VERSION}.zip"

echo "=== 打包文章管理插件 v${VERSION} ==="

# 清理临时目录
STAGE="/tmp/plugin_${PLUGIN_NAME}_pack"
rm -rf "$STAGE"
mkdir -p "$STAGE/backend" "$STAGE/frontend/views" "$STAGE/frontend/api"

# 1. 后端代码
cp -r "$PLUGIN_DIR"/* "$STAGE/backend/"
rm -f "$STAGE/backend/pack.sh"

# 2. 前端代码
if [ -d "$WEB_DIR/src/views/module_article" ]; then
    cp -r "$WEB_DIR/src/views/module_article"/* "$STAGE/frontend/views/"
    echo "  [OK] 前端页面已复制"
else
    echo "  [WARN] 前端页面目录不存在: $WEB_DIR/src/views/module_article"
fi

if [ -d "$WEB_DIR/src/api/module_article" ]; then
    cp -r "$WEB_DIR/src/api/module_article"/* "$STAGE/frontend/api/"
    echo "  [OK] 前端API已复制"
else
    echo "  [WARN] 前端API目录不存在: $WEB_DIR/src/api/module_article"
fi

# 3. plugin.json
cat > "$STAGE/plugin.json" << EOF
{
    "name": "article",
    "title": "文章管理",
    "version": "${VERSION}",
    "description": "文章分类管理与文章内容管理，支持CRUD和搜索",
    "author": "thinkforge",
    "category": "content",
    "icon": "ri:article-line",
    "sort": 50
}
EOF

# 4. README
cat > "$STAGE/README.md" << 'EOF'
# 文章管理插件

## 安装方式

1. 通过插件市场「上传插件」上传本 zip 包
2. 上传成功后点击「安装」按钮

## 功能

- 文章分类管理（新增、编辑、删除、搜索）
- 文章内容管理（新增、编辑、删除、搜索、详情查看）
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

# 清理
rm -rf "$STAGE"
