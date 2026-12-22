// WODDI ad forms: put the network logo at the top of each form (run once as woddi.org@gmail.com).
// Running it again does not add a second logo.
function addLogos() {
  var WGMN_LOGO = '1wDhUgGYQASX9Ju15UApYYC5SgCSgyugk';
  var WNNN_LOGO = '1btVHT5W7Zg8gzxaOpEZoCMrCuUhtpu_Y';
  var forms = [
    ['1un8rYQwvvmGDAbqA-EXjw-82Wep0MmqX6aKxpftSxlU', WGMN_LOGO, 'WODDI Good Mother Network'],
    ['19X4iRiwGviEf1GpICk7iUHG1Ghv4tfYZacHFgDB8wKc', WGMN_LOGO, 'WODDI Good Mother Network'],
    ['1aZn_r7XB0PWo74gDS7FCH6vrcQOyewlKfEYJbMTu6lc', WNNN_LOGO, 'WODDI Nurture NextGen Network'],
    ['1cKFLJYuSeRPKLgBe9Fbvlz4_8jWwFUZEpRCmpJ4LjgM', WNNN_LOGO, 'WODDI Nurture NextGen Network']
  ];
  forms.forEach(function (f) {
    var form = FormApp.openById(f[0]);
    var items = form.getItems(FormApp.ItemType.IMAGE);
    for (var i = 0; i < items.length; i++) if (items[i].getTitle() === f[2]) { Logger.log('Already has its logo: ' + form.getTitle()); return; }
    var img = form.addImageItem().setImage(DriveApp.getFileById(f[1]).getBlob()).setTitle(f[2]).setAlignment(FormApp.Alignment.CENTER).setWidth(260);
    form.moveItem(img.getIndex(), 0);
    Logger.log('Logo added: ' + form.getTitle());
  });
}
