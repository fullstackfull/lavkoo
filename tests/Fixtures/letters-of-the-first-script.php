<?php

/** The letters the rows of a shop were filled with by the first script. It wrote the name and the address of the shop straight into the text; they are marked here. */
return [
    'admin order-received' => [
        'user_type' => 'admin',
        'template_name' => 'order-received',
        'title' => 'New Order Received',
        'body' => '<p><b>Hi {adminName},</b></p><p>We have sent you this email to notify that you have a new order.You will be able to see your orders after login to your panel.</p>',
    ],
    'customer order-place' => [
        'user_type' => 'customer',
        'template_name' => 'order-place',
        'title' => 'Order # {orderId} Has Been Placed Successfully!',
        'body' => '<p><b>Hi {userName},</b></p><p>Your order from {vendorName} has been placed to know the current status of your order click track order</p>',
    ],
    'customer forgot-password' => [
        'user_type' => 'customer',
        'template_name' => 'forgot-password',
        'title' => 'Change Password Request',
        'body' => '<p><b>Hi {userName},</b></p><p>Please click the link below to change your password.</p>',
    ],
    'customer registration-verification' => [
        'user_type' => 'customer',
        'template_name' => 'registration-verification',
        'title' => 'Registration Verification',
        'body' => '<p><b>Hi {userName},</b></p><p>Your verification code is</p>',
    ],
    'customer registration-from-pos' => [
        'user_type' => 'customer',
        'template_name' => 'registration-from-pos',
        'title' => 'Registration Complete',
        'body' => '<p><b>Hi {userName},</b></p><p>Thank you for joining {companyName} Shop.If you want to become a registered customer then reset your password below by using this email. Then you’ll be able to explore the website and app as a registered customer.</p>',
    ],
    'customer account-block' => [
        'user_type' => 'customer',
        'template_name' => 'account-block',
        'title' => 'Account Blocked',
        'body' => '<div><b>Hi {userName},</b></div><div><b><br></b></div><div>Your account has been blocked due to suspicious activity by the admin .To resolve this issue please contact with admin or support center. We apologize for any inconvenience caused.</div><div><br></div><div>Meanwhile, click here to visit the{companyName}shop website</div><div><font color="#0000ff"> <a href="{websiteUrl}" target="_blank">{websiteUrl}</a></font></div>',
    ],
    'customer account-unblock' => [
        'user_type' => 'customer',
        'template_name' => 'account-unblock',
        'title' => 'Account Unblocked',
        'body' => '<div><b>Hi {userName},</b></div><div><b><br></b></div><div>Your account has been successfully unblocked. We appreciate your cooperation in resolving this issue. Thank you for your understanding and patience. </div><div><br></div><div>Meanwhile, click here to visit the{companyName} shop website</div><div><font color="#0000ff"> <a href="{websiteUrl}" target="_blank">{websiteUrl}</a></font></div>',
    ],
    'customer digital-product-download' => [
        'user_type' => 'customer',
        'template_name' => 'digital-product-download',
        'title' => 'Congratulations',
        'body' => '<p>Thank you for choosing {companyName} shop! Your digital product is ready for download. To download your product use your email <b>{emailId}</b> and order # {orderId} below.</b><br></p>',
    ],
    'customer digital-product-otp' => [
        'user_type' => 'customer',
        'template_name' => 'digital-product-otp',
        'title' => 'Digital Product Download OTP Verification',
        'body' => '<p><b>Hi {userName},</b></p><p>Your verification code is</p>',
    ],
    'customer add-fund-to-wallet' => [
        'user_type' => 'customer',
        'template_name' => 'add-fund-to-wallet',
        'title' => 'Transaction Successful',
        'body' => '<div style="text-align: center; ">Amount successfully credited to your wallet .</div><div style="text-align: center; "><br></div>',
    ],
    'vendor registration' => [
        'user_type' => 'vendor',
        'template_name' => 'registration',
        'title' => 'Registration Complete',
        'body' => '<div><b>Hi {vendorName},</b></div><div><b><br></b></div><div>Congratulation! Your registration request has been send to admin successfully! Please wait until admin reviewal. </div><div><br></div><div>meanwhile click here to visit the {companyName} Shop Website</div><div><font color="#0000ff"> <a href="{websiteUrl}" target="_blank">{websiteUrl}</a></font></div>',
    ],
    'vendor registration-approved' => [
        'user_type' => 'vendor',
        'template_name' => 'registration-approved',
        'title' => 'Registration Approved',
        'body' => '<div><b>Hi {vendorName},</b></div><div><b><br></b></div><div>Your registration request has been approved by admin. Now you can complete your store setting and start selling your product on {companyName} Shop. </div><div><br></div><div>Meanwhile, click here to visit the{companyName} shop website</div><div><font color="#0000ff"> <a href="{websiteUrl}" target="_blank">{websiteUrl}</a></font></div>',
    ],
    'vendor registration-denied' => [
        'user_type' => 'vendor',
        'template_name' => 'registration-denied',
        'title' => 'Registration Denied',
        'body' => '<div><b>Hi {vendorName},</b></div><div><b><br></b></div><div>Your registration request has been denied by admin. Please contact with admin or support center if you have any queries.</div><div><br></div><div>Meanwhile, click here to visit the{companyName} shop website</div><div><font color="#0000ff"> <a href="{websiteUrl}" target="_blank">{websiteUrl}</a></font></div>',
    ],
    'vendor account-suspended' => [
        'user_type' => 'vendor',
        'template_name' => 'account-suspended',
        'title' => 'Account Suspended',
        'body' => '<div><b>Hi {vendorName},</b></div><div><b><br></b></div><div>Your account access has been suspended by admin.From now you can access your app and panel again Please contact us for any queries we’re always happy to help.</div><div><br></div><div>Meanwhile, click here to visit the{companyName} shop website</div><div><font color="#0000ff"> <a href="{websiteUrl}" target="_blank">{websiteUrl}</a></font></div>',
    ],
    'vendor account-activation' => [
        'user_type' => 'vendor',
        'template_name' => 'account-activation',
        'title' => 'Account Activation',
        'body' => '<div><b>Hi {vendorName},</b></div><div><b><br></b></div><div>Your account suspension has been revoked by admin. From now you can access your app and panel again Please contact us for any queries we’re always happy to help.</div><div><br></div><div>Meanwhile, click here to visit the{companyName} shop website</div><div><font color="#0000ff"> <a href="{websiteUrl}" target="_blank">{websiteUrl}</a></font></div>',
    ],
    'vendor forgot-password' => [
        'user_type' => 'vendor',
        'template_name' => 'forgot-password',
        'title' => 'Change Password Request',
        'body' => '<p><b>Hi {vendorName},</b></p><p>Please click the link below to change your password.</p>',
    ],
    'vendor order-received' => [
        'user_type' => 'vendor',
        'template_name' => 'order-received',
        'title' => 'New Order Received',
        'body' => '<p><b>Hi {vendorName},</b></p><p>We have sent you this email to notify that you have a new order.You will be able to see your orders after login to your panel.</p>',
    ],
    'delivery-man reset-password-verification' => [
        'user_type' => 'delivery-man',
        'template_name' => 'reset-password-verification',
        'title' => 'OTP Verification For Password Reset',
        'body' => '<p><b>Hi {deliveryManName},</b></p><p>Your verification code is</p>',
    ],
];
