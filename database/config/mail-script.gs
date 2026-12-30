// Sends the emails of the public site on Render, which blocks the mail ports SMTP needs.
// It runs at https://script.google.com in the Gmail account of mail.php:
// Deploy > New deployment > Web app, "Execute as: Me", "Who has access: Anyone".
// Render keeps the web app's address as TEYVAT_MAIL_SCRIPT. It is a secret: whoever has it can send emails from the account.
function doPost(request) {
  const mail = JSON.parse(request.postData.contents);
  const options = { name: mail.name, replyTo: mail.replyTo };
  if (mail.html) {
    options.htmlBody = mail.html;
    options.inlineImages = { 'teyvat-logo': Utilities.newBlob(Utilities.base64Decode(mail.logo), 'image/png') };
  }
  MailApp.sendEmail(mail.to, mail.subject, mail.text, options);
  return ContentService.createTextOutput('sent');
}
