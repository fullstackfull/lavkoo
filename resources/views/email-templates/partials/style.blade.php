<style>
    .lk-mail { box-sizing: border-box; width: 100%; max-width: 600px; margin: 0 auto; padding: 32px 12px 40px; font-family: 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 16px; line-height: 1.7; color: #0B2E22; background-color: #F7F4EA; }
    .lk-mail * { box-sizing: border-box; font-family: 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif; }
    .lk-mail img { max-width: 100%; border: 0; }
    .lk-mail p { margin: 0 0 14px; font-size: 16px; line-height: 1.7; color: #0B2E22; }
    .lk-mail h1 { margin: 0; font-size: 24px; line-height: 1.4; font-weight: 700; color: #053522; }
    .lk-mail h2, .lk-mail h3 { margin: 0 0 8px; font-size: 17px; line-height: 1.5; font-weight: 700; color: #053522; }
    .lk-mail .d-none { display: none; }
    .lk-mail-head { padding: 0 0 24px; text-align: center; }
    .lk-mail-head img { width: auto; height: 52px; max-height: 52px; }
    .lk-mail-card { overflow: hidden; background-color: #FFFFFF; border: 1px solid #E4E0D0; border-radius: 24px; }
    .lk-mail-body { padding: 36px 32px 28px; }
    .lk-mail-opening { padding: 0 0 20px; text-align: center; }
    .lk-mail-opening img { width: 96px; height: auto; margin: 0 0 16px; }
    .lk-mail .view-mail-body a { color: #1E5B4C; font-weight: 700; text-decoration: underline; word-break: break-word; }
    .lk-mail-action { padding: 10px 0 22px; text-align: center; }
    .lk-mail .lk-mail-action a { display: inline-block; padding: 13px 34px; font-size: 16px; line-height: 1.5; font-weight: 700; color: #FFFDF7; text-decoration: none; background-color: #053522; border: 0; border-radius: 999px; }
    .lk-mail-link { margin: 0 0 14px; font-size: 13px; line-height: 1.6; text-align: center; word-break: break-all; }
    .lk-mail .lk-mail-link a { color: #1E5B4C; text-decoration: underline; }
    .lk-mail-code { margin: 6px 0 24px; padding: 18px 12px; font-size: 34px; line-height: 1.3; font-weight: 700; letter-spacing: 8px; text-align: center; color: #053522; background-color: #F7F4EA; border: 1px solid #C9A77E; border-radius: 16px; }
    .lk-mail-panel { margin: 0 0 22px; padding: 20px; background-color: #FBF9F2; border: 1px solid #E4E0D0; border-radius: 16px; }
    .lk-mail-panel > h2 { padding: 0 0 12px; margin: 0 0 14px; border-bottom: 1px solid #C9A77E; }
    .lk-mail .lk-mail-panel h3 { margin-top: 18px; }
    .lk-mail .lk-mail-panel h2 + h3, .lk-mail .lk-mail-panel > h3:first-child { margin-top: 0; }
    .lk-mail-address, .lk-mail-panel #order-information { margin-bottom: 4px; }
    .lk-mail-address + #order-information { margin-top: 18px; }
    .lk-mail table { width: 100%; border-collapse: collapse; }
    .lk-mail td, .lk-mail th { padding: 9px 0; font-size: 15px; line-height: 1.6; font-weight: 400; text-align: start; vertical-align: top; color: #0B2E22; background-color: transparent; border: 0; }
    .lk-mail .lk-mail-rows tr + tr td, .lk-mail .lk-mail-rows tr + tr th { border-top: 1px solid #E4E0D0; }
    .lk-mail .lk-mail-rows th { padding-inline-end: 16px; color: #47604F; }
    .lk-mail .lk-mail-rows .lk-mail-end, .lk-mail .lk-mail-end { padding-inline: 14px 0; text-align: end; white-space: nowrap; }
    .lk-mail .lk-mail-strong { font-weight: 700; color: #053522; }
    .lk-mail .lk-mail-total td { padding-top: 14px; font-size: 18px; font-weight: 700; color: #053522; border-top: 2px solid #053522; }
    .lk-mail .lk-mail-quiet { font-size: 14px; color: #47604F; }
    .lk-mail .lk-mail-thumb { width: 72px; }
    .lk-mail .lk-mail-thumb img { display: block; width: 56px; height: 56px; object-fit: cover; border: 1px solid #E4E0D0; border-radius: 12px; }
    .lk-mail-note { padding: 18px 0 0; border-top: 1px solid #E4E0D0; }
    .lk-mail-note p { font-size: 14px; color: #47604F; }
    .lk-mail-foot { padding: 28px 24px; text-align: center; color: #C7D3C2; background-color: #053522; }
    .lk-mail-foot-name { padding: 0 0 12px; font-size: 18px; font-weight: 700; letter-spacing: 1px; color: #F7F4EA; }
    .lk-mail .lk-mail-foot ul { margin: 0; padding: 0; list-style: none; }
    .lk-mail .lk-mail-foot li { display: inline-block; margin: 0; padding: 4px 10px; font-size: 14px; color: #C7D3C2; }
    .lk-mail .lk-mail-foot li.d-none, .lk-mail .lk-mail-social a.d-none { display: none; }
    .lk-mail .lk-mail-foot p { margin: 8px 0 0; font-size: 13px; color: #C7D3C2; }
    .lk-mail .lk-mail-foot a { font-size: 14px; color: #F7F4EA; text-decoration: none; }
    .lk-mail .lk-mail-foot p a { font-size: 13px; text-decoration: underline; }
    .lk-mail-contact a { display: inline-block; padding: 4px 10px; }
    .lk-mail-social { padding: 14px 0 10px; }
    .lk-mail .lk-mail-social a { display: inline-block; margin: 0 5px; }
    .lk-mail .lk-mail-social img { display: block; width: 32px; height: 32px; }
    @media (max-width: 480px) {
        .lk-mail { padding: 24px 10px 28px; }
        .lk-mail-body { padding: 28px 18px 22px; }
        .lk-mail-panel { padding: 16px 14px; }
        .lk-mail h1 { font-size: 21px; }
        .lk-mail-code { font-size: 28px; letter-spacing: 6px; }
    }
</style>
