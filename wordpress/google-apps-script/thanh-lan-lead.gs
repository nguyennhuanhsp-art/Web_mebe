var SECRET = 'THAY_BANG_MA_TRONG_WORDPRESS';

function doPost(e) {
  try {
    var data = JSON.parse(e.postData.contents);
    if (!data || data.secret !== SECRET) {
      return json_({ ok: false, message: 'Sai mã' });
    }
    var book = SpreadsheetApp.getActive();
    var sheetName = data.source === 'Hội thảo mẹ bầu' ? 'Lead hội thảo' : 'Lead';
    var sheet = book.getSheetByName(sheetName);
    if (!sheet) {
      sheet = book.insertSheet(sheetName);
    }
    if (sheet.getLastRow() === 0) {
      sheet.appendRow(['Lúc', 'Tên', 'Điện thoại', 'Email', 'Giai đoạn', 'Dịch vụ', 'Quận / nơi ở', 'Ngày', 'Lời nhắn', 'Nguồn']);
      sheet.getRange(1, 1, 1, 10).setFontWeight('bold');
      sheet.setFrozenRows(1);
      sheet.getRange('C:C').setNumberFormat('@');
    }
    var row = sheet.getLastRow() + 1;
    sheet.getRange(row, 1, 1, 10).setValues([[
      data.time || '',
      data.name || '',
      String(data.phone || ''),
      data.email || '',
      data.stage || '',
      data.service || '',
      data.district || '',
      data.date || '',
      data.message || '',
      data.source || ''
    ]]);
    sheet.getRange(row, 3).setNumberFormat('@');
    return json_({ ok: true, sheet: sheetName });
  } catch (err) {
    return json_({ ok: false, message: String(err) });
  }
}

function json_(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}
