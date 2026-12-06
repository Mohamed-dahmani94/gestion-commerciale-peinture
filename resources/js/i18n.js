import { reactive } from 'vue';

// Les clés sont les textes français ; le dictionnaire donne la traduction arabe.
// Un texte absent du dictionnaire s'affiche en français.
const ar = {
    'Connexion': 'تسجيل الدخول', 'Identifiant': 'اسم المستعمل', 'Mot de passe': 'كلمة السر', 'Se connecter': 'دخول',
    'Déconnexion': 'خروج', 'Accueil': 'الرئيسية', 'Scanner': 'سكانير', 'Scan': 'سكان',
    'Réception': 'الاستلام', 'Réceptions': 'الاستلامات', 'Nouvelle réception': 'استلام جديد',
    'Conditionnement': 'التعبئة', 'Conditionnements': 'عمليات التعبئة', 'Nouveau conditionnement': 'تعبئة جديدة',
    'Stock': 'الستوك', 'Lots': 'اللوطات', 'Lot': 'اللوط', 'Traçabilité': 'التتبع', 'Rappel de lot': 'تتبع لوط',
    'Commandes': 'الطلبيات', 'Commande': 'طلبية', 'Nouvelle commande': 'طلبية جديدة',
    'Bons de livraison': 'وصولات التسليم', 'BL': 'وصل تسليم', 'Préparer': 'تحضير', 'Préparation': 'التحضير',
    'Retours': 'الإرجاع', 'Retour': 'إرجاع', 'Nouveau retour': 'إرجاع جديد',
    'Clients': 'الزبائن', 'Client': 'الزبون', 'Nouveau client': 'زبون جديد', 'Encaissement': 'تحصيل', 'Encaisser': 'تحصيل',
    'Fournisseur': 'المورد', 'Fournisseurs': 'الموردين', 'Paramètres': 'الإعدادات', 'Utilisateurs': 'المستعملين',
    'Produits': 'المنتوجات', 'Produit': 'المنتوج', 'Couleurs': 'الألوان', 'Couleur': 'اللون', 'Articles': 'المواد', 'Article': 'المادة',
    'Formats': 'الأحجام', 'Format': 'الحجم', 'Emballages': 'التغليف', 'Dépôts': 'المستودعات', 'Dépôt': 'المستودع',
    'Emplacements': 'أماكن التخزين', 'Emplacement': 'مكان التخزين', 'Quantité': 'الكمية', 'Prix': 'السعر', 'Total': 'المجموع',
    'Date': 'التاريخ', 'DLU': 'تاريخ الصلاحية', 'Statut': 'الحالة', 'Enregistrer': 'حفظ', 'Annuler': 'إلغاء', 'Valider': 'تأكيد',
    'Ajouter': 'إضافة', 'Ajouter une ligne': 'إضافة سطر', 'Supprimer': 'حذف', 'Rechercher': 'بحث', 'Rechercher...': 'بحث...',
    'Imprimer': 'طباعة', 'Étiquettes': 'الملصقات', 'Imprimer les étiquettes': 'طباعة الملصقات', 'Fermer': 'إغلاق',
    'Bloquer': 'حظر', 'Débloquer': 'رفع الحظر', 'Bloqué': 'محظور', 'Disponible': 'متوفر', 'Motif': 'السبب',
    'Hors ligne': 'بدون إنترنت', 'En ligne': 'متصل', 'Synchroniser': 'مزامنة', 'en attente': 'في الانتظار',
    'Opérations en attente': 'عمليات في الانتظار', 'Dernière mise à jour': 'آخر تحديث',
    'Livrer': 'تسليم', 'Livré': 'تم التسليم', 'Préparé': 'محضّر', 'Annulé': 'ملغى', 'Confirmer la livraison': 'تأكيد التسليم',
    'Signature du client': 'توقيع الزبون', 'Effacer': 'مسح', 'Photo': 'صورة',
    'Livraison': 'توصيل', 'Enlèvement à l\'usine': 'استلام من المصنع', 'À facturer': 'بفاتورة', 'Sans facture': 'بدون فاتورة',
    'Remise %': 'تخفيض %', 'Solde': 'الرصيد', 'Crédit': 'الكريدي', 'Plafond': 'السقف', 'Téléphone': 'الهاتف', 'Adresse': 'العنوان',
    'Wilaya': 'الولاية', 'Nom': 'الاسم', 'Code': 'الرمز', 'Mode': 'الطريقة', 'Montant': 'المبلغ', 'Espèces': 'نقدا', 'Chèque': 'شيك',
    'Virement': 'تحويل', 'N° chèque': 'رقم الشيك', 'Banque': 'البنك', 'Échéance': 'تاريخ الاستحقاق',
    'Sources (vrac)': 'المصدر (سايب)', 'Bidons produits': 'البيدونات المعبأة', 'Perte': 'الضياع', 'Poids (kg)': 'الوزن (كغ)',
    'Lot fournisseur': 'لوط المورد', 'N° lot fournisseur': 'رقم لوط المورد', 'Unité': 'الوحدة', 'Colisage': 'نوع التغليف', 'Nb colis': 'عدد الطرود',
    'Clients concernés': 'الزبائن المعنيين', 'Origine': 'المصدر', 'Composition': 'التركيب', 'Stock restant': 'الستوك المتبقي',
    'Alertes': 'التنبيهات', 'Aucune alerte': 'لا توجد تنبيهات', 'Quarantaine': 'الحجر', 'Remettre en stock': 'إرجاع للستوك', 'Rebut': 'إتلاف',
    'Réceptionner': 'استلام', 'En attente de validation': 'في انتظار الموافقة', 'Validée': 'مؤكدة', 'Préparée': 'محضّرة', 'Annulée': 'ملغاة',
    'Déclaré': 'مصرّح', 'Reçu': 'مستلم', 'Traité': 'معالج', 'Rôle': 'الدور', 'Actif': 'نشط', 'Droits du commercial': 'صلاحيات البائع',
    'Tarifs': 'الأسعار', 'Prix de base': 'السعر الأساسي', 'Prix spécial': 'سعر خاص', 'Imprimer le BL': 'طباعة الوصل',
    'Lots suggérés': 'اللوطات المقترحة', 'Scanner un lot': 'سكانير لوط', 'Saisir le code': 'أدخل الرمز', 'Ouvrir': 'فتح',
    'Aucun résultat': 'لا توجد نتائج', 'Chargement...': 'جاري التحميل...', 'Enregistré': 'تم الحفظ', 'Erreur': 'خطأ',
    'Enregistré hors ligne : sera envoyé au retour du réseau.': 'تم الحفظ بدون إنترنت: سيُرسل عند عودة الشبكة.',
    'Livreur': 'الموزع', 'Commercial': 'البائع', 'Ouvrier': 'العامل', 'Administrateur': 'المدير', 'Notes': 'ملاحظات',
    'Voir': 'عرض', 'Détail': 'التفاصيل', 'Tous': 'الكل', 'Mes livraisons': 'توصيلاتي', 'Stock détaillé': 'الستوك بالتفصيل',
    'Synthèse': 'الملخص', 'Vrac': 'سايب', 'Bidons': 'بيدونات', 'bidons': 'بيدونات', 'Transfert': 'تحويل', 'Vers': 'إلى', 'De': 'من',
    'Langue': 'اللغة', 'Densité (kg/L)': 'الكثافة (كغ/ل)', 'Seuil d\'alerte': 'حد التنبيه', 'Type': 'النوع',
    'Stockage': 'تخزين', 'Rebut ': 'إتلاف', 'Référence': 'المرجع', 'Libellé': 'التسمية', 'Nouveau': 'جديد', 'Modifier': 'تعديل',
    'Livraisons': 'التوصيلات', 'Règlements': 'الدفعات', 'Avoirs': 'التخفيضات', 'Situation client': 'وضعية الزبون',
    'Fabriqué le': 'تاريخ التعبئة', 'À consommer avant': 'صالح حتى', 'Mettre à jour les données': 'تحديث البيانات',
    'Format libre : poids': 'حجم حر: الوزن', 'Prise (kg)': 'الكمية المأخوذة (كغ)', 'Total pris': 'مجموع المأخوذ',
    'Total conditionné': 'مجموع المعبأ', 'Rechercher un lot': 'البحث عن لوط', 'Exporter (CSV)': 'تصدير (CSV)',
    'Bloquer ce lot et tous les lots issus de lui': 'حظر هذا اللوط وكل اللوطات المصنوعة منه',
    'Entreprise': 'المؤسسة', 'Logo': 'الشعار', 'Aucun logo': 'لا يوجد شعار', 'Activité': 'النشاط',
    'Pied de page des documents': 'تذييل الوثائق', 'Aperçu': 'معاينة', 'Image illisible.': 'الصورة غير صالحة.',
    'L\'image est réduite automatiquement.': 'يتم تصغير الصورة تلقائيا.',
    'Ces informations et le logo apparaissent sur tous les documents imprimés : bons de livraison, factures, étiquettes.': 'هذه المعلومات والشعار تظهر في كل الوثائق المطبوعة: وصولات التسليم، الفواتير، الملصقات.',
};

export const i18n = reactive({ locale: localStorage.getItem('locale') || 'fr' });

export function t(texte) {
    return i18n.locale === 'ar' ? (ar[texte] ?? texte) : texte;
}

export function setLocale(l) {
    i18n.locale = l;
    localStorage.setItem('locale', l);
    document.documentElement.lang = l;
    document.documentElement.dir = l === 'ar' ? 'rtl' : 'ltr';
}

/** Nom localisé d'un objet ayant nom_fr / nom_ar. */
export function nom(o) {
    if (!o) return '';
    return (i18n.locale === 'ar' && o.nom_ar) ? o.nom_ar : (o.nom_fr ?? o.nom ?? '');
}

export function articleLibelle(a) {
    if (!a) return '';
    return `${nom(a.produit)} — ${nom(a.couleur)}`;
}

export const fmt = {
    da: (v) => new Intl.NumberFormat('fr-DZ', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v || 0)) + ' DA',
    n: (v, d = 3) => new Intl.NumberFormat('fr-FR', { maximumFractionDigits: d }).format(Number(v || 0)),
    date: (v) => v ? new Date(v).toLocaleDateString('fr-FR') : '',
};

setLocale(i18n.locale);
