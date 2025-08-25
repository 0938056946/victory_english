<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Mật khẩu mới</title>
</head>
<body style="font-family: 'Segoe UI', Tahoma, sans-serif; background-color: #f4f4f4; padding: 20px;">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
        <tr style="background-color: #4F46E5;">
            <td style="padding: 20px; text-align: center; color: #fff;">
                <h2 style="margin: 0;">🔐 MẬT KHẨU MỚI</h2>
            </td>
        </tr>
        <tr>
            <td style="padding: 30px;">
                <p style="font-size: 16px; color: #333;">Xin chào,</p>
                <p style="font-size: 16px; color: #333;">Hệ thống AIEnglish đã cấp cho bạn một mật khẩu mới như sau:</p>
                
                <div style="margin: 20px 0; text-align: center;">
                    <span style="display: inline-block; background-color: #4F46E5; color: white; padding: 10px 20px; font-size: 18px; border-radius: 5px; letter-spacing: 1px;">
                        {{ $password }}
                    </span>
                </div>

                <p style="font-size: 16px; color: #333;">Vui lòng đăng nhập lại bằng mật khẩu trên và đổi mật khẩu nếu cần.</p>
                <p style="font-size: 16px; color: #333;">Chúc bạn học tốt cùng <strong>AIEnglish</strong>!</p>
            </td>
        </tr>
        <tr>
            <td style="padding: 20px; text-align: center; font-size: 12px; color: #888;">
                © {{ date('Y') }} AIEnglish. All rights reserved.
            </td>
        </tr>
    </table>
</body>
</html>
