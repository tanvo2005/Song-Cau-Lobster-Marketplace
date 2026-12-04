# ADR-0001: Dùng JavaScript cho frontend

- Status: Accepted
- Date: 2026-12-04

## Context

Frontend hiện là scaffold React + Vite dùng TypeScript. Chủ dự án chọn JavaScript/JSX để thống nhất cách triển khai frontend của SC-Lobster.

## Decision

Frontend dùng JavaScript và JSX. Dùng JSDoc cho dữ liệu có cấu trúc và ranh giới module/API cần mô tả; không duy trì TypeScript compiler chỉ để build ứng dụng.

## Consequences

- Vite build trực tiếp mã JSX; lint và test vẫn chạy độc lập.
- Xóa cấu hình và dependencies chỉ phục vụ TypeScript.
- Mọi thay đổi frontend mới tuân theo quy ước JavaScript ở `CONVENTIONS.md`.
