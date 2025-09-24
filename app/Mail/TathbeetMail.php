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

class TathbeetMail extends Mailable
{
    use Queueable, SerializesModels ,ServicesTrait;

    protected $tathbeet;
    protected $smtpUsername;
    protected $smtpPassword;
    protected $fromAddress;
    protected $fromName;

    public function __construct($tathbeet, $smtpUsername, $smtpPassword, $fromAddress, $fromName)
    {
        $this->tathbeet = $tathbeet;
        $this->smtpUsername = $smtpUsername;
        $this->smtpPassword = $smtpPassword;
        $this->fromAddress = $fromAddress;
        $this->fromName = $fromName;
    }


 

    public function build()
    {
        // توليد محتوى HTML من العرض
        $data =['tathbeet'=>$this->tathbeet] ; // تأكد من أن $this->data تحتوي على البيانات اللازمة
        $html = view('pdf.tathbeet', $data)->render();

        // إنشاء ملف PDF باستخدام المحتوى
        $mpdf = $this->pdf($html, 'tathbeet', 'D');

        // توليد اسم فريد لملف PDF
        $filename = 'tathbeet' . uniqid() . '_' . now()->format('Y-m-d_H-i-s') . '.pdf';
        $filePath = public_path('services/' . $filename);

        // حفظ ملف PDF في المسار المحدد
        $mpdf->Output($filePath, 'F');

        Config::set('mail.mailers.smtp.username', $this->smtpUsername);
        Config::set('mail.mailers.smtp.password', $this->smtpPassword);

        // إرفاق ملف PDF بالبريد الإلكتروني
        return $this->from($this->fromAddress, $this->fromName)
            ->view('emails.tathbeet')
            ->with('data', $this->tathbeet)
            ->attach($filePath, [
                'as' => 'tathbeet.pdf',
                'mime' => 'application/pdf',
            ]);
    }
}
