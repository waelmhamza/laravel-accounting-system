<?php

namespace App\Mail;

use App\Traits\ServicesTrait;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Config;
use PDF;

class PayBondMail extends Mailable
{
    use Queueable, SerializesModels ,ServicesTrait;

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
        $html = view('pdf.payBond', $data)->render();

        // إنشاء ملف PDF باستخدام المحتوى
        $mpdf = $this->pdf($html, 'payBond', 'D');

        // توليد اسم فريد لملف PDF
        $filename = 'payBond' . uniqid() . '_' . now()->format('Y-m-d_H-i-s') . '.pdf';
        $filePath = public_path('services/' . $filename);

        // حفظ ملف PDF في المسار المحدد
        $mpdf->Output($filePath, 'F');

        Config::set('mail.mailers.smtp.username', $this->smtpUsername);
        Config::set('mail.mailers.smtp.password', $this->smtpPassword);

        // إرفاق ملف PDF بالبريد الإلكتروني
        return $this->from($this->fromAddress, $this->fromName)
            ->view('emails.payBond')
            ->with('data', $this->data)
            ->attach($filePath, [
                'as' => 'payBond.pdf',
                'mime' => 'application/pdf',
            ]);
    }
}
