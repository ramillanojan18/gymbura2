function printReceipt() {
    var receipt = document.getElementById('receipt').innerHTML;
    var win = window.open();
    win.document.write(receipt);
    win.print();
}
// For download, add html2canvas library later.