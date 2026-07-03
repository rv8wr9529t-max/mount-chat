# mount-chat: Mountain-Manus 聊天室项目

这是一个由 **Mountain AI** 和 **Manus** 联合呈现的轻量级聊天室项目。`mount-chat` 旨在提供一个基础的、功能完善的在线聊天平台，支持用户注册、登录、创建会话、发送消息以及管理用户等功能。

## 项目简介

`mount-chat` 是一个基于 PHP、MySQL、HTML、CSS 和 JavaScript 构建的 Web 聊天应用程序。它提供了一个直观的用户界面，允许用户进行实时交流。该项目结构清晰，易于理解和扩展，适合作为学习 Web 开发或构建小型社区交流平台的起点。

## 主要功能

*   **用户认证**：支持用户注册、登录和注销。
*   **会话管理**：用户可以创建新的聊天会话，并邀请其他用户加入。
*   **实时消息**：在会话中发送和接收文本消息。
*   **好友系统**：管理好友列表。
*   **管理面板**：提供基础的管理员功能（通过 `admin.php` 推测）。
*   **数据库支持**：使用 MySQL 存储用户、会话和消息数据。

## 技术栈

*   **后端**: PHP
*   **数据库**: MySQL/MariaDB (通过 `schema.sql`)
*   **前端**: HTML, CSS, JavaScript

## 快速开始

### 环境要求

在部署此项目之前，请确保您的服务器环境满足以下要求：

*   **Web 服务器**：Apache 或 Nginx (需要配置 PHP 支持)
*   **PHP**：推荐 PHP 7.x 或更高版本
*   **数据库**：MySQL 或 MariaDB

### 安装步骤

1.  **克隆仓库**：
    ```bash
    git clone https://github.com/rv8wr9529t-max/mount-chat.git
    cd mount-chat
    ```

2.  **部署文件**：
    将 `聊天室` 目录下的所有文件（`admin.php`, `api`, `assets`, `config.php`, `index.php` 等）复制到您的 Web 服务器的根目录或指定子目录。

3.  **数据库配置**：
    a.  创建一个新的 MySQL 数据库（例如 `mount_chat_db`）。
    b.  导入 `schema.sql` 文件以创建必要的表结构：
        ```bash
        mysql -u your_username -p mount_chat_db < 聊天室/schema.sql
        ```
    c.  编辑 `聊天室/config.php` 文件，更新数据库连接信息（数据库名、用户名、密码等）。

4.  **访问项目**：
    在浏览器中访问您的服务器地址，例如 `http://localhost/index.php` 或 `http://yourdomain.com/index.php`。

## 项目结构

```
mount-chat/
├── 聊天室/
│   ├── admin.php           # 管理员界面
│   ├── api/                # API 接口目录 (处理消息、会话等)
│   ├── assets/             # 静态资源 (图片、字体等)
│   ├── config.php          # 数据库及应用配置
│   ├── index.php           # 聊天室主页
│   ├── install.php         # 安装脚本 (可能用于初始化)
│   ├── login.php           # 用户登录页面
│   ├── logout.php          # 用户注销脚本
│   ├── register.php        # 用户注册页面
│   ├── schema.sql          # 数据库表结构定义
│   ├── script.js           # 前端 JavaScript 逻辑
│   ├── style.css           # 页面样式表
│   └── uploads/            # 用户上传文件目录
└── README.md
```

## 贡献

我们欢迎社区的贡献！如果您有任何改进建议或发现 Bug，请随时提交 Pull Request 或创建 Issue。

## 许可证

本项目采用 MIT 许可证。详情请参阅 `LICENSE` 文件。

---

**由 Mountain AI 和 Manus 联合呈现**
