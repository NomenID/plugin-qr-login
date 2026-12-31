# QR Login

电脑上显示二维码，手机扫码确认后完成登录。手机端不用重新输密码，电脑端也不用装任何东西。

QR Login 是独立项目，不属于 Nomen 本体，按 Apache-2.0 单独发布：
<https://github.com/NomenID/plugin-qr-login>。需要 Nomen 1.21.0 或更新版本。

## 装着它

把目录放进 `plugins/qr-login/`，然后：

```bash
php bin/nomen plugins migrate qr-login
php bin/nomen plugins enable qr-login
```

启用后，登录页的「更多登录方式」里会多一项「扫码登录」，点进去是一张二维码。
头像菜单里会多一项「扫一扫」，只在手机 / 平板这类指针不精确的设备上出现；电脑端不显示这个入口。
扫码页需要登录后才能打开，未登录时先走正常登录，登录后回到扫码页。

## 怎么走

1. 电脑打开登录页，在「更多登录方式」里选「扫码登录」，页面请求一张一次性二维码。
2. 手机上用扫码页（或带原生扫码的客户端）扫这张码，直接进入确认页。
3. 确认页一打开，电脑上的二维码就换成「已识别，请在手机上确认」；确认后换成「已确认」，然后跳回原来的 `redirect_to`。
4. 确认页显示请求登录的设备和当前账号，可以勾「这是公共设备」再确认。

`/special/qr-login/confirm` 是旧地址，会 301 到 `/qr-login/confirm`，老二维码仍然可用。

二维码本身是一个指向确认页的地址，所以手机用系统相机扫也能打开；确认页仍然要求登录并二次确认。

「这是公共设备」和密码登录里的同名选项是同一套会话口径：只发浏览器会话 cookie，关掉浏览器就退出。

## 设置

| 键 | 默认 | 说明 |
| --- | --- | --- |
| `ttl` | `120` | 二维码有效期，60–600 秒 |
| `poll_interval` | `500` | 电脑端检查确认状态的间隔，10–10000 毫秒；小于 10 的值直接忽略并回到默认值 |
| `status_rate_per_second` | `5` | `/qr-login/status` 每个 IP 每秒最多查询次数，1–1000 |
| `status_rate_per_minute` | `200` | `/qr-login/status` 每个 IP 每分钟最多查询次数，1–60000 |
| `mode` | `login` | `login` 只认登录确认地址；`link` 允许打开本站及额外域名下的链接 |
| `extra_hosts` | 空 | `link` 模式下允许打开的额外域名，逗号分隔 |

设置值在「接入点」或插件设置页里改，存 `config/plugins/qr-login.settings.json`。
`/special/version` 的「插件挂载点」里会列出 `/qr-login/start`、`/qr-login/scan`、`/qr-login/confirm` 三个入口。

## 安全口径

- 数据库只存 token 的 SHA-256；明文 token 只在创建它的浏览器和二维码里出现。
- token 绑定创建它的浏览器会话，换一个会话拿同一个 token 查不到状态。
- 一次性消费；确认后由电脑端原子地取走，重复请求拿不到第二次。
- 默认 120 秒过期；创建和状态查询按 IP 限流，确认按账号限流。
- 确认页显示请求设备、IP、时间、地点和当前账号；不是自己发起的登录可以直接取消。
- 站点或账号要求两步验证时，电脑端在扫码确认后还会走第二步验证。

## 扩展点

| 钩子 | 用途 |
| --- | --- |
| `qrlogin.allowed_hosts` | 过滤扫码页允许打开的域名列表 |
| `qrlogin.device.label` | 改写确认页上的设备名称 |
| `qrlogin.created` | 二维码创建后触发，参数是 `redirect_to` 和设备名 |
| `qrlogin.approval.allowed` | 返回 `false` 拒绝这次确认，参数是请求行和用户 id |
| `qrlogin.approved` | 手机确认后触发，参数是请求行、用户 id、是否公共设备 |
| `qrlogin.denied` | 手机取消后触发，参数是请求行、用户 id |
| `qrlogin.login` | 电脑端完成登录前触发，参数是用户行、是否公共设备 |

站点特有的行为放在另一个插件里，用这些钩子接；核心插件不写死任何站点。

## 浏览器支持

扫码页优先用 `BarcodeDetector`，没有时退回自带的 jsQR。相机需要 HTTPS 和用户授权；
不支持相机的浏览器仍可从相册选一张二维码图片。

jsQR 见 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)。

## 许可

Apache-2.0，见 [LICENSE](LICENSE)。
