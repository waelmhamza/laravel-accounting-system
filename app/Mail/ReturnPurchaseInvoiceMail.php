<?php

namespace App\Mail;

use App\Traits\ServicesTrait;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Config;
use PDF;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class ReturnPurchaseInvoiceMail extends Mailable
{
    use Queueable, SerializesModels,ServicesTrait;

    protected $data;
    protected $smtpUsername;
    protected $smtpPassword;
    protected $fromAddress;
    protected $fromName;

    public function __construct($data, $smtpUsername, $smtpPassword, $fromAddress, $fromName)
    {
        $this->data = $data;
        $this->smtpUsername = $smtpUsername;
        $this->smtpPassword = $smtpPassword;
        $this->fromAddress = $fromAddress;
        $this->fromName = $fromName;
    }





    public function build()
    {
        // توليد محتوى HTML من العرض
        $data = $this->data; // تأكد من أن $this->data تحتوي على البيانات اللازمة
        $html = view('pdf.returnPurchaseInvoice', $data)->render();

        // إنشاء ملف PDF باستخدام المحتوى
        $mpdf = $this->pdf($html, 'returnPurchaseInvoice', 'D');

        // توليد اسم فريد لملف PDF
        $filename = 'returnPurchaseInvoice' . uniqid() . '_' . now()->format('Y-m-d_H-i-s') . '.pdf';
        $filePath = public_path('services/' . $filename);

        // حفظ ملف PDF في المسار المحدد
        $mpdf->Output($filePath, 'F');

        Config::set('mail.mailers.smtp.username', $this->smtpUsername);
        Config::set('mail.mailers.smtp.password', $this->smtpPassword);

        // إرفاق ملف PDF بالبريد الإلكتروني
        return $this->from($this->fromAddress, $this->fromName)
            ->view('emails.returnPurchaseInvoice')
            ->with('data', $this->data)
            ->attach($filePath, [
                'as' => 'returnPurchaseInvoice.pdf',
                'mime' => 'application/pdf',
            ]);
    }
}
