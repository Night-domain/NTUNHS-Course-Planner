# 網站安全檢測計畫與驗收紀錄

> **狀態：待執行**。本文件是測試清單，不代表正式安全測試已通過。

## 範圍

- 測試對象：此專案所部署之測試環境，**不是北護正式校務網站**。
- 使用示範帳號與示範課程資料；測試前備份 MySQL。
- 重大修改與侵入性測試只在本機／隔離測試環境執行。

## 設計防護（應逐項實際驗證）

| 項目 | 實作位置 | 預定驗證 |
|---|---|---|
| 密碼雜湊 `password_hash` | `app/actions.php` | 資料庫不可看到明碼 |
| 登入速率限制 | `login_attempts` | 多次錯誤登入暫時封鎖 |
| 角色授權檢查 | `require_admin`、`owned_plan` | 學生不能存取管理者資料 |
| 預備陳述式 | `query()`/PDO | SQL Injection 測試 |
| 輸出編碼 | `esc()` | XSS 測試 |
| CSRF token | `csrf_field()`/`verify_csrf()` | 無 token 無法變更資料 |
| Cookie 安全旗標 | `app/bootstrap.php` | HttpOnly、SameSite、HTTPS Secure |
| CSV 上傳校驗 | `do_import_preview` | 錯誤格式、超大檔與重複班別拒絕 |
| 分享連結撤銷／期限 | `share_links` | 過期／撤銷不可讀 |
| 匯入交易一致性 | `do_import_publish` | 失敗資料庫回滾 |
| 資料庫設定不公開 | `.env`、`public/` | GitHub/HTTP 無密鑰 |

## 正式掃描流程

1. 完成 GitHub Actions `PHP Check` 與 `Semgrep PHP Security Scan`；儲存 CI 執行紀錄。
2. 啟動授權測試環境，使用 OWASP ZAP Baseline 執行被動安全檢查：
   ```bash
   docker run --rm -v "$(pwd)/zap-out:/zap/wrk/:rw" -t ghcr.io/zaproxy/zaproxy:stable zap-baseline.py -t https://YOUR-TEST-SITE.example/ -r zap-report.html
   ```
   在 Windows PowerShell 中，掛載語法需依 Docker Desktop 調整。**不得對學校官方網站執行。**
3. 人工測試跨帳號方案讀取／修改、未登入管理 API、CSRF、錯誤資料匯入、XSS、SQL Injection 防護。
4. 記錄發現日期、危害程度、重現步驟、修正檔案／commit、複測結果。
5. 只有完成掃描與人工測試後，才能標記「已通過」。

## 測試紀錄（尚未填寫）

| 測試日期 | 測試方式 | 結果 | 證據位置 | 修正／複測 |
|---|---|---|---|---|
| 待執行 | GitHub Actions CI | 待執行 | — | — |
| 待執行 | Semgrep | 待執行 | — | — |
| 待執行 | ZAP Baseline | 待執行 | — | — |
| 待執行 | 人工授權測試 | 待執行 | — | — |
