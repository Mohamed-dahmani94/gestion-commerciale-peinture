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

// Tableau de bord, statistiques et nouvelle interface
Object.assign(ar, {
    'Tableau de bord': 'لوحة القيادة', 'Statistiques': 'الإحصائيات', 'Synchronisation': 'المزامنة', 'Plus': 'المزيد',
    'Production': 'الإنتاج', 'Ventes': 'المبيعات', 'Administration': 'الإدارة', 'Gestion commerciale': 'التسيير التجاري',
    'Bonjour': 'مرحبا', 'Ce mois-ci': 'هذا الشهر', 'Tout voir': 'عرض الكل', 'vs période précédente': 'مقارنة بالفترة السابقة',
    'Scanner un lot': 'سكان لوط', 'Préparer les commandes': 'تحضير الطلبيات', 'Commandes à traiter': 'طلبيات للمعالجة',
    'Rien à préparer pour le moment': 'لا شيء للتحضير حاليا', 'seuil': 'الحد',
    "Chiffre d'affaires TTC": 'رقم الأعمال TTC', 'Encaissements': 'المداخيل', 'Quantité vendue': 'الكمية المباعة',
    'Créances clients': 'ديون الزبائن', 'Créances': 'الديون', 'clients': 'زبائن', "clients doivent de l'argent": 'زبائن عليهم ديون',
    'Ventes des 30 derniers jours': 'مبيعات آخر 30 يوم', 'Montant TTC des BL, avec et sans facture': 'مبلغ وصولات التسليم، بفاتورة وبدون فاتورة',
    'Avec facture': 'بفاتورة', 'Avec ou sans facture': 'بفاتورة أو بدون', "Part du chiffre d'affaires": 'حصة من رقم الأعمال',
    'du CA': 'من رقم الأعمال', 'Perte au conditionnement': 'الضياع في التعبئة', 'conditionnés': 'معبأة', 'Kilos conditionnés': 'الكيلوغرامات المعبأة',
    'Meilleurs clients': 'أحسن الزبائن', 'Articles les plus vendus': 'المواد الأكثر مبيعا', "Chiffre d'affaires TTC sur la période": 'رقم الأعمال TTC خلال الفترة',
    'Ventes par format': 'المبيعات حسب الحجم', 'Kilos vendus': 'الكيلوغرامات المباعة', 'Par commercial': 'حسب الكومارسيال',
    "Chiffre d'affaires de son portefeuille clients": 'رقم أعمال زبائنه', 'Sans commercial': 'بدون كومارسيال',
    "Ce que chaque client doit aujourd'hui": 'ما يدين به كل زبون اليوم', 'Barre rouge : plafond de crédit dépassé': 'الخط الأحمر: تجاوز سقف الكريدي',
    'Aucune donnée sur la période': 'لا توجد بيانات في هذه الفترة', 'Voir le tableau': 'عرض الجدول', 'Voir le graphique': 'عرض المنحنى', 'Période': 'الفترة',
    'par jour': 'حسب اليوم', 'par mois': 'حسب الشهر', 'comparé à': 'مقارنة مع',
    '7 jours': '7 أيام', '30 jours': '30 يوم', 'Ce mois': 'هذا الشهر', '3 mois': '3 أشهر', 'Cette année': 'هذه السنة', '12 mois': '12 شهر',
    'Entrez vos identifiants pour continuer.': 'أدخل معلوماتك للمتابعة.', 'Fonctionne aussi sans réseau, une fois connecté.': 'يخدم حتى بلا ريزو بعد الدخول.',
    'erreur(s)': 'خطأ', 'Plafond dépassé': 'تجاوز السقف', 'Changer': 'تغيير', 'Nom, code ou téléphone': 'الاسم، الرمز أو الهاتف', 'Aucun client': 'لا يوجد زبون',
    'Périmé': 'منتهي الصلاحية', 'DLU < 30 j': 'الصلاحية < 30 يوم', 'DLU < 90 j': 'الصلاحية < 90 يوم', 'périmé depuis': 'منتهي منذ', 'j': 'يوم', 'expire aujourd\'hui': 'تنتهي اليوم', 'reste': 'يتبقى', 'Prix unitaire': 'سعر الوحدة', 'tarif': 'التسعيرة', 'Prix sans tarif : la commande sera validée par l\'administrateur.': 'سعر بدون تسعيرة: ستتم المصادقة على الطلبية من طرف المدير.', 'Prix sous le tarif au-delà de votre remise autorisée : la commande sera validée par l\'administrateur.': 'سعر أقل من التسعيرة بأكثر من التخفيض المسموح: ستتم المصادقة على الطلبية من طرف المدير.', 'Une ligne n\'a pas de prix.': 'أحد الأسطر بدون سعر.', 'Lot conseillé': 'اللوط المقترح', 'Aucun lot disponible en stock pour cet article.': 'لا يوجد لوط متوفر في المخزون لهذه المادة.', 'Scannez les lots pris pour cette ligne.': 'امسح اللوطات المأخوذة لهذا السطر.', 'Livraison partielle (le reste sera préparé plus tard)': 'تسليم جزئي (يُحضّر الباقي لاحقاً)', 'Toutes les lignes doivent être scannées avant de valider.': 'يجب مسح كل الأسطر قبل المصادقة.', 'lot périmé': 'لوط منتهي الصلاحية', 'ligne déjà complète': 'السطر مكتمل', 'DLU proche': 'الصلاحية قريبة', 'Modifier le client': 'تعديل الزبون', 'Plafond de crédit': 'سقف الدين', 'Modifiable par l\'administrateur seulement.': 'يعدّله المدير فقط.',
    'Aperçu du bon': 'معاينة الوصل', 'Appliquer': 'تطبيق', 'Argent seulement': 'المال فقط', 'Au': 'إلى', 'Aucun règlement': 'لا توجد تسديدات', 'Aucune créance': 'لا توجد ديون', 'Aujourd\'hui': 'اليوم', 'Chèque n°': 'صك رقم', 'Clôture': 'الختام', 'Compte': 'الحساب', 'Du': 'من', 'Encaissé': 'المحصّل', 'Entrée': 'دخول', 'Entrées par mode': 'المداخيل حسب طريقة الدفع', 'Exporter CSV': 'تصدير CSV', 'Hors virements entre comptes et mouvements annulés.': 'دون التحويلات بين الحسابات والحركات الملغاة.', 'Imprimer le bon de réception': 'طباعة وصل الاستلام', 'Imprimer le journal': 'طباعة اليومية', 'Imprimer le rapport': 'طباعة التقرير', 'Imprimer le reçu': 'طباعة الوصل', 'Marchandise et argent': 'السلع والمال', 'Marchandise seulement': 'السلع فقط', 'Meilleurs encaissements clients': 'أكبر التحصيلات من الزبائن', 'Mois': 'الشهر', 'Montant de l\'achat': 'مبلغ الشراء', 'Net': 'الصافي', 'Oui': 'نعم', 'Ouverture': 'الافتتاح', 'Personnalisée': 'مخصصة', 'Plus grosses créances clients': 'أكبر ديون الزبائن', 'RAPPORT DE TRÉSORERIE': 'تقرير الخزينة', 'Rapport': 'تقرير', 'Relevé détaillé par période': 'كشف مفصل حسب الفترة', 'Solde au début': 'الرصيد في البداية', 'Solde d\'ouverture': 'الرصيد الافتتاحي', 'Solde de clôture': 'الرصيد الختامي', 'Solde net': 'الرصيد الصافي', 'Solde à la fin': 'الرصيد في النهاية', 'Sortie': 'خروج', 'Sorties par catégorie': 'المصاريف حسب الفئة', 'Total de la page': 'مجموع الصفحة', 'Tous les modes': 'كل طرق الدفع', 'Tous les utilisateurs': 'كل المستخدمين', 'Tout l\'historique': 'كل السجل', 'Utilisateur': 'المستخدم', 'aujourd\'hui': 'اليوم', 'par': 'بواسطة', 'Édité le': 'صدر في', 'État des comptes': 'وضعية الحسابات', 'Évolution sur 12 mois': 'التطور على 12 شهرا', 'échéance': 'الاستحقاق', 'Autre': 'أخرى', 'Ajustement': 'تعديل',
    'Annuler cette fabrication programmée ?': 'إلغاء هذا التصنيع المبرمج؟', 'Aucun besoin : pas de fabrication programmée avec recette.': 'لا احتياجات: لا يوجد تصنيع مبرمج بوصفة.', 'Besoin': 'الاحتياج', 'Besoins en matières': 'الاحتياجات من المواد', 'Celui du format': 'الخاص بالصيغة', 'Colis': 'الطرد', 'Colis (ex. Carton)': 'الطرد (مثال: كرتون)', 'Colisage (facultatif)': 'التعبئة في طرود (اختياري)', 'Colisages': 'الطرود', 'Date prévue': 'التاريخ المبرمج', 'Dim': 'أحد', 'Démarrer': 'بدء', 'Emplacement fixe': 'المكان الثابت', 'Emplacements fixes': 'الأماكن الثابتة', 'En cours': 'جارٍ', 'En stock': 'في المخزون', 'Fabrication programmée : elle sera marquée terminée à l\'enregistrement.': 'تصنيع مبرمج: سيُعلَّم منتهيا عند التسجيل.', 'Fabrications prévues ou en cours jusqu\'à la fin de la période, retards compris.': 'عمليات التصنيع المبرمجة أو الجارية حتى نهاية الفترة، مع المتأخرة.', 'Format (vide : tous)': 'الصيغة (فارغ: الكل)', 'Formats par produit': 'الصيغ حسب المنتج', 'Jeu': 'خميس', 'Lancer la fabrication': 'إطلاق التصنيع', 'Lun': 'إثنين', 'Manque': 'النقص', 'Mar': 'ثلاثاء', 'Matière': 'المادة', 'Matière manquante': 'مادة ناقصة', 'Matières manquantes à cette date': 'مواد ناقصة في هذا التاريخ', 'Mer': 'أربعاء', 'Moins de 30 jours': 'أقل من 30 يوما', 'Moins de 90 jours': 'أقل من 90 يوما', 'OK': 'جيد', 'Ordre': 'الترتيب', 'Programme': 'البرنامج', 'Programme de fabrication': 'برنامج التصنيع', 'Programmer': 'برمجة', 'Programmer une fabrication': 'برمجة تصنيع', 'Précédent': 'السابق', 'Prévue': 'مبرمجة', 'Périmés': 'منتهية الصلاحية', 'Quantité (kg)': 'الكمية (كغ)', 'Quarantaine seulement': 'الحجر فقط', 'Sam': 'سبت', 'Semaine': 'الأسبوع', 'Suivant': 'التالي', 'Terminée': 'منتهية', 'Toutes': 'الكل', 'Unités par colis': 'وحدات في الطرد', 'Ven': 'جمعة', 'Vrac à conditionner': 'سائب للتعبئة', 'lignes': 'أسطر', 'lots': 'لوطات',
    'Personnaliser': 'تخصيص', 'Glissez les cartes pour les déplacer (ou flèches), choisissez leur taille, masquez celles qui ne servent pas.': 'اسحب البطاقات لنقلها (أو استعمل الأسهم)، اختر حجمها، وأخفِ ما لا تحتاجه.', 'Disposition par défaut': 'الترتيب الافتراضي', 'Terminer': 'إنهاء', 'Cartes masquées': 'البطاقات المخفية', 'Monter': 'إلى الأعلى', 'Descendre': 'إلى الأسفل', 'Masquer': 'إخفاء', 'Petite': 'صغيرة', 'Moyenne': 'متوسطة', 'Large': 'عريضة', 'Actions rapides': 'إجراءات سريعة', 'Chiffres du mois': 'أرقام الشهر', 'Fabrications de la semaine': 'تصنيعات الأسبوع', 'Aucune fabrication programmée': 'لا يوجد تصنيع مبرمج', 'Pas de caisse personnelle': 'لا يوجد صندوق شخصي', 'Encaissé aujourd\'hui': 'المحصّل اليوم', 'Classification': 'التصنيف', 'Recalculer maintenant': 'إعادة الحساب الآن', 'Nouvelle catégorie': 'فئة جديدة', 'Modifier la catégorie': 'تعديل الفئة', 'Chaque tiers reçoit la première catégorie (dans l\'ordre) dont toutes les règles sont vraies. Une catégorie sans règle prend tout le reste. Une catégorie choisie à la main sur la fiche n\'est jamais remplacée.': 'كل زبون أو مورد يأخذ أول فئة (حسب الترتيب) تتحقق كل قواعدها. الفئة دون قاعدة تأخذ الباقي. الفئة المختارة يدويا في البطاقة لا تُستبدل أبدا.', 'Sans catégorie': 'دون فئة', 'Choisis à la main': 'مختارة يدويا', 'Aucune catégorie': 'لا توجد فئات', 'Tous les autres': 'كل الباقين', 'et': 'و', 'Règles (toutes doivent être vraies)': 'القواعد (يجب أن تتحقق كلها)', 'Retirer': 'حذف', 'Ajouter une règle': 'إضافة قاعدة', 'Sans règle : la catégorie prend tous les tiers non classés avant elle.': 'دون قاعدة: تأخذ الفئة كل من لم يُصنّف قبلها.', 'choisie à la main': 'مختارة يدويا', 'Revenir au calcul automatique': 'العودة إلى الحساب التلقائي', 'Chiffre d\'affaires TTC des 12 derniers mois': 'رقم الأعمال بالرسوم لآخر 12 شهرا', 'Chiffre d\'affaires TTC depuis le début': 'رقم الأعمال بالرسوم منذ البداية', 'Nombre de livraisons sur 12 mois': 'عدد التسليمات خلال 12 شهرا', 'Solde dû': 'الرصيد المستحق', 'Dépassement du plafond (DA)': 'تجاوز السقف (دج)', 'Jours depuis la dernière livraison': 'أيام منذ آخر تسليم', 'Jours depuis le dernier règlement': 'أيام منذ آخر تسديد', 'Ancienneté (jours)': 'الأقدمية (أيام)', 'Achats TTC des 12 derniers mois': 'المشتريات بالرسوم لآخر 12 شهرا', 'Achats TTC depuis le début': 'المشتريات بالرسوم منذ البداية', 'Nombre de réceptions sur 12 mois': 'عدد الاستلامات خلال 12 شهرا', 'Jours depuis la dernière réception': 'أيام منذ آخر استلام',
    'Impression': 'الطباعة', 'Ce navigateur n\'a pas ouvert l\'impression. Fabriquez un PDF de la page : vous pourrez l\'imprimer, l\'envoyer ou l\'enregistrer.': 'هذا المتصفح لم يفتح الطباعة. أنشئ ملف PDF للصفحة: يمكنك طباعته أو إرساله أو حفظه.', 'Préparation du PDF…': 'جارٍ تحضير ملف PDF…', 'Obtenir le PDF': 'الحصول على ملف PDF', 'Ouvrir dans Chrome': 'فتح في كروم',
    'Enlèvement': 'استلام من المصنع', 'Choisir un article': 'اختر مادة', 'Aucun BL en attente de livraison.': 'لا يوجد وصل في انتظار التسليم.', 'Aucun bon de livraison.': 'لا توجد وصولات تسليم.', 'Voir tous les BL': 'عرض كل الوصولات', 'Cette page n\'a pas pu s\'afficher.': 'تعذر عرض هذه الصفحة.', 'Rechargez l\'application ; si le problème continue, envoyez une capture de ce message.': 'أعد تحميل التطبيق؛ إذا استمر المشكل، أرسل صورة لهذه الرسالة.', 'Recharger': 'إعادة التحميل', 'en stock': 'في المخزون', 'rupture': 'نفد المخزون', 'Pas de prix pour ce format.': 'لا يوجد سعر لهذا الحجم.', 'ligne(s)': 'سطر', 'Peinture': 'الصباغة', 'Retour': 'رجوع', 'Imprimer': 'طباعة',
});

// Trésorerie, fournisseurs, soldes
Object.assign(ar, {
    'Finances': 'المالية', 'Trésorerie': 'الخزينة', 'Soldes': 'الأرصدة', 'Caisses, chèques et banque': 'الصناديق، الشيكات والبنك',
    'Trésorerie totale': 'مجموع الخزينة', 'comptes': 'حسابات', 'Caisse': 'صندوق', 'Chèques à encaisser': 'شيكات للتحصيل',
    'Nouvelle opération': 'عملية جديدة', 'Virement entre comptes': 'تحويل بين الحسابات', 'Entrées': 'المداخيل', 'Sorties': 'المصاريف',
    'Résultat de trésorerie': 'صافي الخزينة', 'Encaissements clients': 'تحصيلات الزبائن', 'Recettes diverses': 'مداخيل أخرى', 'Apports': 'إيداعات',
    'Paiements fournisseurs': 'دفعات الموردين', 'Dépenses': 'المصاريف', 'Remboursements clients': 'تعويضات الزبائن', 'Retraits': 'السحوبات',
    'Dépenses par catégorie': 'المصاريف حسب النوع', 'Sur la période': 'خلال الفترة', 'Mouvements': 'الحركات', 'Tous les mouvements': 'كل الحركات',
    'Virements': 'التحويلات', 'Aucun mouvement': 'لا توجد حركات', 'Afficher plus': 'عرض المزيد', 'Annuler ce mouvement ?': 'إلغاء هذه الحركة؟',
    'Mois dernier': 'الشهر الماضي', 'Dépense': 'مصروف', 'Recette': 'مدخول', 'Apport': 'إيداع', 'Retrait': 'سحب', 'Payer un fournisseur': 'دفع لمورد',
    'Choisir': 'اختر', 'doit': 'عليه', 'De': 'من', 'Vers': 'إلى', 'Payé depuis': 'مدفوع من', 'Versé sur': 'مودع في', 'Catégorie': 'النوع',
    'Montant négatif pour diminuer le solde (écart de caisse).': 'مبلغ سالب لإنقاص الرصيد (فرق في الصندوق).', 'n° chèque, virement, facture': 'رقم الشيك، التحويل، الفاتورة',
    'Choisissez une catégorie.': 'اختر النوع.', 'Ma caisse': 'صندوقي', 'à remettre': 'للتسليم', "Aujourd'hui": 'اليوم',
    'Nouveau fournisseur': 'مورد جديد', 'Aucun fournisseur': 'لا يوجد مورد', 'fournisseurs': 'موردين', 'on leur doit': 'علينا لهم',
    'Achats': 'المشتريات', 'Achat': 'شراء', 'Payé': 'مدفوع', 'Inactif': 'غير نشط', 'réceptions': 'استلامات', 'dernière le': 'آخرها في',
    'Nom / raison sociale': 'الاسم / الشركة', 'auto si vide': 'تلقائي إذا فارغ', 'Modifier': 'تعديل', 'Modifier le fournisseur': 'تعديل المورد',
    'Payer': 'دفع', 'Reste à payer': 'الباقي للدفع', 'Avance versée': 'تسبيق مدفوع', 'Soldé': 'مسدد', 'Relevé': 'كشف الحساب', 'Relevé de compte': 'كشف الحساب',
    'Paiements': 'الدفعات', 'Paiement': 'دفعة', 'Pièce': 'الوثيقة', 'Libellé': 'البيان', 'Aucune opération': 'لا توجد عمليات', 'Aucune réception': 'لا يوجد استلام',
    'Aucun paiement': 'لا توجد دفعات', 'Annuler ce paiement ?': 'إلغاء هذه الدفعة؟', 'Réf.': 'مرجع', 'Corriger le montant': 'تصحيح المبلغ', "Montant de l'achat": 'مبلغ الشراء',
    'Valeur calculée (quantité × prix)': 'القيمة المحسوبة (الكمية × السعر)', 'Montant de la facture TTC': 'مبلغ الفاتورة TTC', 'si différent': 'إذا كان مختلفا',
    'Ce que les clients nous doivent et ce que nous devons aux fournisseurs': 'ما يدين به الزبائن لنا وما ندين به للموردين',
    'À recevoir des clients': 'لنا عند الزبائن', 'À payer aux fournisseurs': 'علينا للموردين', 'Position nette': 'الوضعية الصافية', 'À recevoir − à payer': 'لنا − علينا',
    'avances': 'تسبيقات', 'avance': 'تسبيق', 'Plus gros solde': 'أكبر رصيد', 'Dernier paiement le plus ancien': 'أقدم دفعة', 'Masquer les soldes à zéro': 'إخفاء الأرصدة الصفرية',
    'Aucun solde à afficher': 'لا توجد أرصدة', 'payé le': 'دفع في', 'aucun paiement': 'لا دفع', 'Ventes': 'المبيعات',
    'Comptes de trésorerie': 'حسابات الخزينة', 'Catégories de dépenses': 'أنواع المصاريف', 'Par défaut pour': 'افتراضي لـ', 'Caisse de': 'صندوق',
    'Caisse de (commercial / livreur)': 'صندوق (كومارسيال / ليفرور)', 'Solde de départ': 'الرصيد الأولي', 'Sens': 'الاتجاه', 'RIB': 'RIB',
});


// Corrections de la procédure : commandes soldées, remboursement des retours, paiement par réception, factures
Object.assign(ar, {
    'Livrée': 'مسلّمة', 'Soldée': 'مغلقة', 'Solder': 'إغلاق الطلبية', 'Le reste de la commande ne sera pas livré.': 'باقي الطلبية لن يُسلَّم.',
    'Commande servie en partie : soldez-la si le reste ne sera pas livré.': 'طلبية مُسلّمة جزئيا: أغلقها إذا كان الباقي لن يُسلَّم.',
    'Avoir': 'رصيد للزبون', 'Remboursé en espèces': 'مُعوَّض نقدا', 'Avoir + espèces': 'رصيد + نقدا', 'Rendu en espèces': 'مُرجَع نقدا',
    'Le retour passe en avoir sur le compte du client. Un remboursement en espèces se fait ensuite, à part.': 'الإرجاع يُسجَّل رصيدا في حساب الزبون. التعويض نقدا يتم بعد ذلك على حدة.',
    'Rembourser en espèces': 'تعويض نقدا', 'Rembourser': 'تعويض', "L'argent sort de votre caisse.": 'المال يخرج من صندوقك.', 'Au plus': 'على الأكثر',
    'Périmé': 'منتهي الصلاحية',
    'Réception payée': 'الاستلام المدفوع', 'facultatif': 'اختياري', 'Paiement sur le compte, sans réception précise': 'دفعة على الحساب، بدون استلام محدد',
    'reste': 'الباقي', 'Payée': 'مدفوعة',
    'Factures': 'الفواتير', 'Facture': 'فاتورة', 'Nouvelle facture': 'فاتورة جديدة', 'Créer la facture': 'إنشاء الفاتورة', 'Aucune facture': 'لا توجد فواتير',
    'Aucun BL livré à facturer pour ce client.': 'لا يوجد وصل مُسلَّم للفوترة لهذا الزبون.', 'Imprimer la facture': 'طباعة الفاتورة',
});

// Stock : historique des mouvements
Object.assign(ar, {
    'Tout le stock': 'كل الستوك', 'Produits finis': 'المنتجات النهائية', 'Lot, n° fournisseur, emballage...': 'لوط، رقم المورد، تغليف...',
    'Matière première (vrac)': 'المادة الأولية (سايب)', 'Produits finis (bidons)': 'المنتجات النهائية (بيدونات)', 'pcs': 'قطعة',
    'Conditionnement (vrac utilisé)': 'تعبئة (سايب مستعمل)', 'Conditionnement (bidons produits)': 'تعبئة (بيدونات منتجة)',
    'Conditionnement (emballages)': 'تعبئة (تغليف)', 'Annulation de BL': 'إلغاء وصل التسليم', 'Retour client': 'إرجاع زبون',
    'Transfert (arrivée)': 'تحويل (وصول)', 'Transfert (départ)': 'تحويل (خروج)', 'Inventaire': 'الجرد', 'Rebut': 'إتلاف',
    'Voir le stock': 'عرض الستوك',
});


// Fabrication, recettes et négoce
Object.assign(ar, {
    'Fabrication': 'التصنيع', 'Transformer les matières premières en produit fini': 'تحويل المواد الأولية إلى منتج نهائي',
    'Nouvelle recette': 'وصفة جديدة', 'Nouvelle fabrication': 'تصنيع جديد', 'Ordres de fabrication': 'أوامر التصنيع', 'Recettes': 'الوصفات',
    'Aucune fabrication pour le moment.': 'لا يوجد تصنيع حاليا.', 'Rendement': 'المردود', 'Aucune recette.': 'لا توجد وصفات.',
    'Créez une recette : les matières premières et leurs quantités pour une quantité de produit fini.': 'أنشئ وصفة: المواد الأولية وكمياتها لكمية من المنتج النهائي.',
    'pour': 'لـ', 'Inactive': 'غير مفعلة', 'Active': 'مفعلة', 'Fabriquer': 'تصنيع', 'Modifier la recette': 'تعديل الوصفة',
    'Nom de la recette': 'اسم الوصفة', 'ex. Vinylique blanc standard': 'مثال: فينيل أبيض عادي', 'Produit fini obtenu': 'المنتج النهائي المحصل',
    'Pour (kg)': 'لـ (كغ)', 'Matières premières': 'المواد الأولية', 'Ajouter une matière': 'إضافة مادة', 'Total des matières': 'مجموع المواد',
    'Aucune matière première : créez des articles de nature « Matière première » dans Paramètres → Articles.': 'لا توجد مواد أولية: أنشئ مواد من نوع « مادة أولية » في الإعدادات ← المواد.',
    "Ordre d'ajout, temps de mélange...": 'ترتيب الإضافة، مدة الخلط...',
    'Matières utilisées': 'المواد المستعملة', 'Obtenu': 'المحصل', 'Lot créé': 'اللوط المنشأ', 'Mettre en bidons': 'تعبئة في بيدونات',
    'Voir le lot': 'عرض اللوط', 'Produit à fabriquer': 'المنتج المراد تصنيعه', 'Sans recette': 'بدون وصفة',
    'Aucune recette : saisissez les matières à la main.': 'لا توجد وصفة: أدخل المواد يدويا.', 'Créer une recette': 'إنشاء وصفة',
    'Produit fini': 'منتج نهائي', 'Quantité à produire (kg)': 'الكمية المراد إنتاجها (كغ)', 'Matières premières utilisées': 'المواد الأولية المستعملة',
    'Prévu': 'المقرر', 'Pris': 'المأخوذ', 'Stock insuffisant': 'الستوك غير كاف', 'il manque': 'ينقص',
    'Aucun lot disponible en stock.': 'لا يوجد لوط متوفر في الستوك.', 'Produit obtenu': 'المنتج المحصل', 'Quantité obtenue (kg)': 'الكمية المحصلة (كغ)',
    'sinon la plus proche des matières': 'وإلا الأقرب من المواد', 'Plus que les matières pesées (eau, solvant non suivis ?)': 'أكثر من المواد الموزونة (ماء أو مذيب غير مسجل؟)',
    'Valider la fabrication': 'تأكيد التصنيع', 'Vrac (kg ou L)': 'سايب (كغ أو لتر)', 'Négoce : prêt à vendre': 'تجارة: جاهز للبيع', 'Négoce': 'تجارة',
    'Négoce (revendu tel quel)': 'تجارة (يعاد بيعه كما هو)', 'Matière première': 'مادة أولية', 'Poids unitaire (kg)': 'وزن الوحدة (كغ)',
    'unités': 'وحدات', 'unité': 'وحدة', 'facultatif': 'اختياري', 'Prêt à vendre (bidons et négoce)': 'جاهز للبيع (بيدونات وتجارة)',
    'Fabriqué': 'مصنّع', 'Produits en vrac (à conditionner)': 'منتجات سايبة (للتعبئة)', 'Nature': 'النوع', 'Couleur (facultatif)': 'اللون (اختياري)',
    'Fabrication (matières utilisées)': 'تصنيع (مواد مستعملة)', 'Fabrication (produit obtenu)': 'تصنيع (منتج محصل)',
});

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
    return a.couleur ? `${nom(a.produit)} — ${nom(a.couleur)}` : nom(a.produit);
}

// En arabe, un montant « 12 500 DA » doit rester d'un bloc, de gauche à droite (isolation Unicode)
const iso = (txt) => (i18n.locale === 'ar' ? `\u2066${txt}\u2069` : txt);

export const fmt = {
    da: (v) => iso(fmtBrut.da(v)),
    n: (v, d = 3) => fmtBrut.n(v, d),
    date: (v) => fmtBrut.date(v),
    da0: (v) => iso(fmtBrut.da0(v)),
};

/** Formats sans isolation (exports CSV, calculs d'affichage). */
export const fmtBrut = {
    da: (v) => new Intl.NumberFormat('fr-DZ', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v || 0)) + ' DA',
    n: (v, d = 3) => new Intl.NumberFormat('fr-FR', { maximumFractionDigits: d }).format(Number(v || 0)),
    date: (v) => v ? new Date(v).toLocaleDateString('fr-FR') : '',
    // montant arrondi au dinar, pour les tableaux de bord
    da0: (v) => new Intl.NumberFormat('fr-DZ', { maximumFractionDigits: 0 }).format(Math.round(Number(v || 0))) + ' DA',
};

setLocale(i18n.locale);
