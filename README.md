# SPEAK.ZONE

**SPEAK.ZONE**은 PHP와 PostgreSQL을 기반으로 개발한 웹 커뮤니티 게시판입니다.
사용자 간 자유로운 게시물 작성과 소통을 중심으로, 게시물 관리 및 사용자 활동 기능을 제공합니다.

> [**SPEAK.ZONE v0.0.0 · Alpha**](https://speak-zone.onrender.com/)
> 
> 현재 일부 공개 중인 개발 단계의 서비스입니다.


## 1. Overview

**SPEAK.ZONE**은 사용자 중심의 커뮤니티 환경을 목표로 개발하고 있습니다.

- 회원 계정 기반의 사용자 시스템
- 게시물 및 댓글을 통한 커뮤니케이션
- 좋아요와 싫어요를 통한 콘텐츠 반응
- 사용자 및 게시물 활동 데이터 관리
- OTP 기반의 관리자 인증 시스템


## 2. Features

### User System
- 회원가입 및 로그인
- 로그아웃

### Community
- 게시물 작성 및 조회
- 게시물 목록 및 상세 페이지
- 댓글 작성 및 관리
- 좋아요 및 싫어요
- 인기 카테고리 및 게시물 랭킹
- 사용자 활동 랭킹

### Administration
- 관리자 계정 관리
- Google Authenticator 등 TOTP 호환 앱을 이용한 2단계 인증
- 관리자 임명 및 해임
- 접근 및 인증 기록 관리

### In Development
- 관리자 공지 시스템
- 사용자 알림 시스템
- 내 계정 페이지
- 게시물 임시 저장
- 사용자 검색


## 3. Tech Stack

| Category | Technology |
|---|---|
| Frontend | HTML, SCSS, JavaScript |
| Backend | PHP 8.3, PDO |
| Database | PostgreSQL (Aiven) |
| Authentication | Google2FA, TOTP |
| QR Code | chillerlan/php-qrcode |
| Dependency Management | Composer |
| Deployment | Render, Docker |


## 4. Security & Logging

서비스의 관리자 인증과 접근 기록 관리를 위해 다음 기능을 구현했습니다.

- TOTP(Time-based One-Time Password) 기반 2단계 인증
- AES-256-GCM을 이용한 OTP 비밀키 암호화
- 관리자 페이지 접근 및 인증 시도 기록
- 모든 페이지 IP 주소, 요청 방식, 요청 경로 및 User-Agent 기록
- 관리자 권한 및 세션 검증


## 5. Development History

| Date | Update |
|---|---|
| 2026.12.26 | 다중 기기 OTP 등록 기능 추가 |
| 2026.12.24 | 관리자 OTP 인증 시스템 추가 |
| 2026.12.19 | MySQL에서 PostgreSQL로 DBMS 마이그레이션 |
| 2026.12.19 | MySQLi에서 PDO 기반 데이터베이스 접근으로 전환 |


## 6. Developer Info

**이준혁 (aortera)**

| Platform | Link |
|---|---|
| GitHub | [github.com/aortera](https://github.com/aortera) |
| Instagram | [@a0rtera](https://instagram.com/a0rtera) |
| Velog | [@zzephyr_](https://velog.io/@zzephyr_/posts) |
| Portfolio | [aortera.github.io](https://aortera.github.io/) |

---

© 2026 **AORTERA**. All rights reserved.