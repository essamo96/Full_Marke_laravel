<tr>
<td>
<table class="footer" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center" style="padding: 35px; background-color: #f8fafc;">
{{ Illuminate\Mail\Markdown::parse($slot) }}
<div style="margin-top: 20px; margin-bottom: 20px;">
    <!-- Facebook -->
    <a href="https://facebook.com/fullmarkacademy" style="display: inline-block; margin: 0 10px; text-decoration: none;">
        <img src="https://fullmarkacademy.com/site/images/mail/facebook.png" alt="Facebook" style="width: 24px; height: 24px;">
    </a>
    <!-- Instagram -->
    <a href="https://instagram.com/fullmarkacademy" style="display: inline-block; margin: 0 10px; text-decoration: none;">
        <img src="https://fullmarkacademy.com/site/images/mail/instagram.png" alt="Instagram" style="width: 24px; height: 24px;">
    </a>
    <!-- WhatsApp -->
    <a href="{{ \App\Support\SupportContact::whatsappUrl() ?? 'https://wa.me/message/fullmarkacademy' }}" style="display: inline-block; margin: 0 10px; text-decoration: none;">
        <img src="https://fullmarkacademy.com/site/images/mail/whatsapp.png" alt="WhatsApp" style="width: 24px; height: 24px;">
    </a>
</div>
<p style="color: #64748b; font-size: 12px; margin: 0;">
    &copy; {{ date('Y') }} Full Mark Academy. جميع الحقوق محفوظة.
</p>
</td>
</tr>
</table>
</td>
</tr>
