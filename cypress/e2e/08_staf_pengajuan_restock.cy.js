describe('Hak akses pengajuan restock untuk Staf Gudang', () => {
  it('menonaktifkan tombol pengajuan dan menjelaskan bahwa hanya Manajer Operasional yang dapat mengajukan', () => {
    cy.loginAs('staf');
    cy.visit('/analytics?tab=simulation');

    cy.get('select[aria-label="Pilih Barang untuk Dilihat Grafiknya"]')
      .should('be.visible');

    cy.contains('button', /Buat Draf Pemesanan|Ajukan Restock Manual/i)
      .should('be.visible')
      .and('be.disabled')
      .parent()
      .should('have.attr', 'title', 'Pengajuan restock hanya dapat dilakukan oleh Manajer Operasional');
  });
});
