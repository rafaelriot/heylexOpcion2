/**
 * Heylex API Client & Mock Adapter
 * Simulates REST API endpoints until the real backend services are available.
 * Easily switch to real API by setting `USE_MOCK = false` and providing `API_BASE_URL`.
 * Supports Multitenancy (Multiple communities/buildings, resident billing status, license toggling).
 */

const HeylexAPI = (function () {
  const USE_MOCK = true;
  const API_BASE_URL = 'https://api.heylex.mx/v1'; // Configurable al recibir la API real

  // Storage keys for persistent mock experience
  const STORAGE_KEY_AUTH = 'heylex_auth_session';
  const STORAGE_KEY_INVITES = 'heylex_user_invites';
  const STORAGE_KEY_COMMUNITIES = 'heylex_communities_db';
  const STORAGE_KEY_RESIDENTS = 'heylex_residents_db';
  const STORAGE_KEY_ENROLLMENT_CODES = 'heylex_enrollment_codes_db';
  const STORAGE_KEY_CUOTAS = 'heylex_cuotas_db';
  const STORAGE_KEY_PAGOS = 'heylex_pagos_db';
  const STORAGE_KEY_ACCESS_LOGS = 'heylex_access_logs_db';

  // Seed default cuotas (Finanzas Condominales)
  const SEED_CUOTAS = [
    {
      id: 1,
      communityId: 'com_001',
      residentId: 'usr_001',
      residentName: 'Ing. Carlos Mendoza R.',
      unit: 'Casa 42-B',
      concept: 'Mantenimiento Mensual Noviembre 2026',
      type: 'ordinaria',
      amount: 1850.00,
      dueDate: '2026-11-10',
      status: 'pendiente',
      createdAt: '2026-11-01 00:00:00'
    },
    {
      id: 2,
      communityId: 'com_001',
      residentId: 'usr_001',
      residentName: 'Ing. Carlos Mendoza R.',
      unit: 'Casa 42-B',
      concept: 'Mantenimiento Mensual Octubre 2026',
      type: 'ordinaria',
      amount: 1850.00,
      dueDate: '2026-10-10',
      status: 'pagada',
      createdAt: '2026-10-01 00:00:00'
    },
    {
      id: 3,
      communityId: 'com_001',
      residentId: 'usr_002',
      residentName: 'Lic. Ana Sofía Garza',
      unit: 'Casa 18-A',
      concept: 'Mantenimiento Mensual Octubre 2026',
      type: 'ordinaria',
      amount: 1850.00,
      dueDate: '2026-10-10',
      status: 'vencida',
      createdAt: '2026-10-01 00:00:00'
    },
    {
      id: 4,
      communityId: 'com_001',
      residentId: 'usr_002',
      residentName: 'Lic. Ana Sofía Garza',
      unit: 'Casa 18-A',
      concept: 'Mantenimiento Mensual Septiembre 2026',
      type: 'ordinaria',
      amount: 1850.00,
      dueDate: '2026-09-10',
      status: 'vencida',
      createdAt: '2026-09-01 00:00:00'
    },
    {
      id: 5,
      communityId: 'com_001',
      residentId: 'usr_004',
      residentName: 'Sra. Valeria Ortiz Blanco',
      unit: 'Casa 03-C',
      concept: 'Mantenimiento Mensual Agosto 2026',
      type: 'ordinaria',
      amount: 1850.00,
      dueDate: '2026-08-10',
      status: 'vencida',
      createdAt: '2026-08-01 00:00:00'
    },
    {
      id: 6,
      communityId: 'com_001',
      residentId: 'usr_004',
      residentName: 'Sra. Valeria Ortiz Blanco',
      unit: 'Casa 03-C',
      concept: 'Mantenimiento Mensual Septiembre 2026',
      type: 'ordinaria',
      amount: 1850.00,
      dueDate: '2026-09-10',
      status: 'vencida',
      createdAt: '2026-09-01 00:00:00'
    },
    {
      id: 7,
      communityId: 'com_001',
      residentId: 'usr_004',
      residentName: 'Sra. Valeria Ortiz Blanco',
      unit: 'Casa 03-C',
      concept: 'Mantenimiento Mensual Octubre 2026',
      type: 'ordinaria',
      amount: 1850.00,
      dueDate: '2026-10-10',
      status: 'vencida',
      createdAt: '2026-10-01 00:00:00'
    },
    {
      id: 8,
      communityId: 'com_001',
      residentId: 'usr_003',
      residentName: 'Dr. David Ruiz Calderón',
      unit: 'Lote 07',
      concept: 'Renta Palapa & Asador de Convivencia',
      type: 'amenidad',
      amount: 650.00,
      dueDate: '2026-11-05',
      status: 'pagada',
      createdAt: '2026-11-01 10:00:00'
    }
  ];

  // Seed default pagos realizados
  const SEED_PAGOS = [
    {
      id: 1,
      cuotaId: 2,
      folio: 'REC-2026-00084',
      residentId: 'usr_001',
      residentName: 'Ing. Carlos Mendoza R.',
      unit: 'Casa 42-B',
      concept: 'Mantenimiento Mensual Octubre 2026',
      type: 'ordinaria',
      amount: 1850.00,
      paymentMethod: 'transferencia',
      reference: 'SPEI-BBVA-7829104',
      receiptUrl: 'recibos/rec_00084.pdf',
      paidAt: '2026-10-05 11:22:15',
      status: 'verificado',
      adminName: 'Ing. Carlos Morales (Admin)',
      notes: 'Pago puntual con transferencia bancaria SPEI'
    },
    {
      id: 2,
      cuotaId: 8,
      folio: 'REC-2026-00109',
      residentId: 'usr_003',
      residentName: 'Dr. David Ruiz Calderón',
      unit: 'Lote 07',
      concept: 'Renta Palapa & Asador de Convivencia',
      type: 'amenidad',
      amount: 650.00,
      paymentMethod: 'efectivo',
      reference: 'REC-CAJA-044',
      receiptUrl: 'recibos/rec_00109.pdf',
      paidAt: '2026-11-01 14:00:00',
      status: 'verificado',
      adminName: 'Lic. Mariana Gómez (Admin)',
      notes: 'Liquidación en caseta de vigilancia para evento'
    }
  ];

  function getStoredCuotas() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY_CUOTAS);
      if (!raw) {
        localStorage.setItem(STORAGE_KEY_CUOTAS, JSON.stringify(SEED_CUOTAS));
        return SEED_CUOTAS;
      }
      return JSON.parse(raw);
    } catch (e) {
      return SEED_CUOTAS;
    }
  }

  function saveStoredCuotas(cuotas) {
    try {
      localStorage.setItem(STORAGE_KEY_CUOTAS, JSON.stringify(cuotas));
    } catch (e) {
      console.error('Error saving cuotas to localStorage', e);
    }
  }

  function getStoredPagos() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY_PAGOS);
      if (!raw) {
        localStorage.setItem(STORAGE_KEY_PAGOS, JSON.stringify(SEED_PAGOS));
        return SEED_PAGOS;
      }
      return JSON.parse(raw);
    } catch (e) {
      return SEED_PAGOS;
    }
  }

  function saveStoredPagos(pagos) {
    try {
      localStorage.setItem(STORAGE_KEY_PAGOS, JSON.stringify(pagos));
    } catch (e) {
      console.error('Error saving pagos to localStorage', e);
    }
  }

  const SEED_ACCESS_LOGS = [
    { id: 55, type: 'usuario', name: 'Santos Jim Gon', unit: 'Casa 42-B', vehiclePlate: 'WSR-4421', direction: 'entrada', result: 'permitido', reason: 'Usuario activo', timestamp: '2026-10-31 15:42:10', guardId: 721 },
    { id: 54, type: 'visita', name: 'Lic. Roberto Garza', unit: 'Lote 18-A', vehiclePlate: 'VHK-9920', direction: 'entrada', result: 'permitido', reason: 'QR activo', timestamp: '2026-10-31 15:20:00', guardId: 721 },
    { id: 53, type: 'visita', name: 'Repartidor DHL Express', unit: 'Casa 10', vehiclePlate: 'TB-1102', direction: 'entrada', result: 'denegado', reason: 'QR expirado', timestamp: '2026-10-31 14:55:18', guardId: 721 },
    { id: 52, type: 'usuario', name: 'Dra. Patricia Silva', unit: 'Casa 42-B', vehiclePlate: 'WSR-4421', direction: 'salida', result: 'permitido', reason: 'Usuario activo', timestamp: '2026-10-31 14:10:05', guardId: 721 },
    { id: 51, type: 'visita', name: 'Ing. Fernando Tapia', unit: 'Casa 05', vehiclePlate: 'WSA-7781', direction: 'entrada', result: 'permitido', reason: 'QR activo', timestamp: '2026-10-31 13:30:45', guardId: 721 },
    { id: 50, type: 'visita', name: 'Servicio Técnico Telmex', unit: 'Casa 14-C', vehiclePlate: 'WSR-9011', direction: 'salida', result: 'permitido', reason: 'Salida de visita', timestamp: '2026-10-31 12:45:00', guardId: 721 },
    { id: 49, type: 'usuario', name: 'Lic. Gerardo Núñez', unit: 'Lote 03', vehiclePlate: 'WSP-2234', direction: 'entrada', result: 'denegado', reason: 'Licencia inactiva', timestamp: '2026-10-31 11:15:22', guardId: 721 }
  ];

  function getStoredAccessLogs() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY_ACCESS_LOGS);
      if (!raw) {
        localStorage.setItem(STORAGE_KEY_ACCESS_LOGS, JSON.stringify(SEED_ACCESS_LOGS));
        return SEED_ACCESS_LOGS;
      }
      return JSON.parse(raw);
    } catch (e) {
      return SEED_ACCESS_LOGS;
    }
  }

  function saveStoredAccessLogs(logs) {
    try {
      localStorage.setItem(STORAGE_KEY_ACCESS_LOGS, JSON.stringify(logs));
    } catch (e) {
      console.error('Error saving access logs to localStorage', e);
    }
  }

  // Seed default enrollment codes
  const SEED_ENROLLMENT_CODES = [
    { id: 1, code: 'INV-WQGX1M', type: 'residente', used: 4, maxUses: 10, createdAt: '2026-06-10 14:54:04', expiresAt: '2026-12-31 23:59:59', status: 'activo' },
    { id: 2, code: 'INV-IB8LL3', type: 'residente', used: 6, maxUses: 10, createdAt: '2026-10-01 18:21:30', expiresAt: '2026-11-30 23:59:59', status: 'activo' },
    { id: 3, code: 'ADM-SEC2026', type: 'administrador', used: 1, maxUses: 5, createdAt: '2026-01-15 09:00:00', expiresAt: '2026-12-31 23:59:59', status: 'activo' }
  ];

  function getStoredEnrollmentCodes() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY_ENROLLMENT_CODES);
      if (!raw) {
        localStorage.setItem(STORAGE_KEY_ENROLLMENT_CODES, JSON.stringify(SEED_ENROLLMENT_CODES));
        return SEED_ENROLLMENT_CODES;
      }
      return JSON.parse(raw);
    } catch (e) {
      return SEED_ENROLLMENT_CODES;
    }
  }

  function saveStoredEnrollmentCodes(codes) {
    try {
      localStorage.setItem(STORAGE_KEY_ENROLLMENT_CODES, JSON.stringify(codes));
    } catch (e) {
      console.error('Error saving enrollment codes to localStorage', e);
    }
  }

  // Seed default communities (Multitenant)
  const SEED_COMMUNITIES = [
    {
      id: 'com_001',
      name: 'Residencial Cumbres Del Ángel',
      type: 'Fraccionamiento Horizontal',
      address: 'Av. Universidad 402, Villahermosa, Tabasco',
      adminIds: ['usr_admin_01', 'usr_admin_02'],
      monthlyFee: 1850.00,
      currency: 'MXN',
      totalUnits: 45
    },
    {
      id: 'com_002',
      name: 'Torre Altavista Condominios',
      type: 'Edificio Vertical',
      address: 'Paseo Tabasco 2000, Villahermosa, Tabasco',
      adminIds: ['usr_admin_01'],
      monthlyFee: 2400.00,
      currency: 'MXN',
      totalUnits: 32
    },
    {
      id: 'com_003',
      name: 'Parque Logístico & Industrial Olmeca',
      type: 'Parque Industrial / Mixto',
      address: 'Carretera Villahermosa - Cárdenas Km 12',
      adminIds: ['usr_admin_02'],
      monthlyFee: 5200.00,
      currency: 'MXN',
      totalUnits: 18
    }
  ];

  // Generic Male & Female Illustrated Avatars (from the 6-avatar corporate sheet)
  const MALE_AVATARS = [
    'avatars/male-1.png', // Hombre con barba y saco oscuro
    'avatars/male-2.png', // Hombre con lentes y camisa azul
    'avatars/male-3.png'  // Hombre con lentes, saco café y corbata roja
  ];

  const FEMALE_AVATARS = [
    'avatars/female-1.png', // Mujer con cabello oscuro y saco marino
    'avatars/female-2.png', // Mujer con cabello castaño claro y lentes
    'avatars/female-3.png'  // Mujer con chongo alto y blusa rosa
  ];

  // Automatic Gender Detector ('M' | 'F') from user object or full name
  function detectGender(userOrName) {
    if (userOrName && typeof userOrName === 'object') {
      const explicit = String(userOrName.gender || '').toUpperCase().trim();
      if (explicit === 'F' || explicit === 'MUJER' || explicit === 'FEMALE') return 'F';
      if (explicit === 'M' || explicit === 'HOMBRE' || explicit === 'MALE') return 'M';
    }

    const rawName =
      typeof userOrName === 'string'
        ? userOrName
        : (userOrName && userOrName.name) || '';

    const normalized = rawName
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/\([^)]*\)/g, ' ')
      .trim();

    if (!normalized) return 'M';

    const tokens = normalized
      .split(/[\s.]+/)
      .map((t) => t.trim())
      .filter(Boolean);

    // 1. Check gender-specific courtesy/academic prefixes
    const femalePrefixes = ['sra', 'srta', 'dra', 'mtra', 'inga', 'arqa', 'licda', 'contadora', 'dona', 'profa'];
    const malePrefixes = ['sr', 'dr', 'mtro', 'don', 'prof'];

    for (const tk of tokens) {
      if (femalePrefixes.includes(tk)) return 'F';
      if (malePrefixes.includes(tk)) return 'M';
    }

    // 2. Strip neutral professional prefixes to inspect the given first name
    const neutralPrefixes = new Set([
      'ing', 'lic', 'arq', 'cp', 'c', 'p', 'c.p', 'residente', 'admin', 'administrador', 'propietario'
    ]);
    const nameTokens = tokens.filter((tk) => !neutralPrefixes.has(tk));
    const firstName = nameTokens[0] || tokens[0] || '';

    const femaleNames = new Set([
      'ana', 'sofia', 'valeria', 'carmen', 'mariana', 'maria', 'laura', 'fernanda',
      'gabriela', 'patricia', 'andrea', 'paola', 'lucia', 'elena', 'claudia', 'veronica',
      'alejandra', 'daniela', 'adriana', 'natalia', 'beatriz', 'silvia', 'rosa', 'teresa',
      'leticia', 'monica', 'isabel', 'guadalupe', 'rocio', 'karla', 'carla', 'diana',
      'brenda', 'camila', 'renata', 'ximena', 'paulina', 'marisol', 'alicia', 'irene',
      'sara', 'elizabeth', 'raquel', 'susana', 'lorena', 'norma', 'blanca', 'estela',
      'martha', 'marta', 'julia', 'cecilia', 'victoria', 'regina', 'vanessa', 'jessica'
    ]);

    const maleNames = new Set([
      'carlos', 'roberto', 'david', 'guillermo', 'fernando', 'alejandro', 'jorge', 'luis',
      'miguel', 'jose', 'juan', 'pedro', 'ricardo', 'eduardo', 'francisco', 'manuel',
      'arturo', 'sergio', 'raul', 'hector', 'daniel', 'rafael', 'javier', 'antonio',
      'jesus', 'angel', 'marco', 'marcos', 'martin', 'cesar', 'oscar', 'ruben', 'andres',
      'diego', 'pablo', 'gabriel', 'alberto', 'enrique', 'gerardo', 'mauricio', 'alfredo',
      'hugo', 'armando', 'omar', 'ivan', 'edgar', 'gustavo', 'rodrigo', 'ernesto', 'julio', 'victor'
    ]);

    if (femaleNames.has(firstName)) return 'F';
    if (maleNames.has(firstName)) return 'M';

    // 3. Heuristic fallback by Spanish name ending
    if (firstName.endsWith('a') && !['luca', 'borja', 'bautista', 'josue'].includes(firstName)) {
      return 'F';
    }
    return 'M';
  }

  function getAvatarVariantIndex(userOrName, poolLength) {
    if (userOrName && typeof userOrName === 'object' && typeof userOrName.avatarVariant === 'number') {
      return Math.abs(userOrName.avatarVariant - 1) % poolLength;
    }
    const key =
      typeof userOrName === 'string'
        ? userOrName
        : (userOrName && (userOrName.id || userOrName.name || userOrName.email)) || 'default';
    let sum = 0;
    for (let i = 0; i < key.length; i++) {
      sum = (sum + key.charCodeAt(i)) % 997;
    }
    return sum % poolLength;
  }

  function getAvatarForUser(userOrName) {
    const gender = detectGender(userOrName);
    const pool = gender === 'F' ? FEMALE_AVATARS : MALE_AVATARS;
    const idx = getAvatarVariantIndex(userOrName, pool.length);
    return pool[idx];
  }

  function normalizeUserRecord(user) {
    if (!user) return user;
    const gender = detectGender(user);
    const community = user.community || {
      id: user.communityId === 'com_002' ? 1 : 2,
      name: user.communityName || (user.communityId === 'com_002' ? 'Fraccionamiento Residencial Modelo' : 'Residencial Cumbres Del Ángel'),
      address: user.address || 'Av. Paseo de las Lomas #100, Villahermosa, Tabasco',
      zone: user.zone || 'Privada Los Robles',
      unit: user.unit || 'Casa 42-B'
    };
    const membership = user.membership || {
      status: user.licenseStatus || 'ACTIVE',
      canGenerateOwnQr: (user.licenseStatus || 'ACTIVE') === 'ACTIVE',
      canInviteVisitors: (user.licenseStatus || 'ACTIVE') === 'ACTIVE',
      licensePlan: 'Plan Residencial Premium',
      validUntil: 'Indefinida (Suscripción Activa)',
      suspensionReason: user.suspensionReason || null
    };
    return {
      ...user,
      community,
      membership,
      gender,
      avatar: getAvatarForUser({ ...user, gender })
    };
  }

  // Seed default mock users (Admins & Residents)
  const SEED_USERS = [
    // 1. Administrador Multitenant (gestiona Cumbres y Altavista)
    {
      id: 'usr_admin_01',
      email: 'admin@heylex.mx',
      password: 'admin123',
      name: 'Lic. Roberto Morales (Admin)',
      gender: 'M',
      avatarVariant: 1,
      phone: '+52 993 311 2233',
      role: 'ADMINISTRADOR',
      avatar: MALE_AVATARS[0],
      assignedCommunities: ['com_001', 'com_002']
    },
    // 2. Administrador Alterno (gestiona Cumbres y Parque Industrial)
    {
      id: 'usr_admin_02',
      email: 'superadmin@heylex.mx',
      password: 'admin123',
      name: 'Arq. Mariana Estrada (Admin)',
      gender: 'F',
      avatarVariant: 1,
      phone: '+52 993 422 5566',
      role: 'ADMINISTRADOR',
      avatar: FEMALE_AVATARS[0],
      assignedCommunities: ['com_001', 'com_003']
    },
    // 3. Residente Al Corriente (Cumbres)
    {
      id: 'usr_001',
      email: 'residente@heylex.mx',
      password: 'password123',
      name: 'Ing. Carlos Mendoza R.',
      gender: 'M',
      avatarVariant: 1,
      phone: '+52 993 123 4567',
      role: 'RESIDENTE',
      avatar: MALE_AVATARS[0],
      communityId: 'com_001',
      zone: 'Privada Los Robles',
      unit: 'Casa 42-B',
      licenseStatus: 'ACTIVE',
      monthsDue: 0,
      debtAmount: 0.00,
      lastPaymentDate: '2026-10-05',
      suspensionReason: null
    },
    // 4. Residente Moroso / Suspendido (Cumbres)
    {
      id: 'usr_002',
      email: 'suspendido@heylex.mx',
      password: 'password123',
      name: 'Lic. Ana Sofía Garza',
      gender: 'F',
      avatarVariant: 1,
      phone: '+52 993 987 6543',
      role: 'RESIDENTE',
      avatar: FEMALE_AVATARS[0],
      communityId: 'com_001',
      zone: 'Privada Los Robles',
      unit: 'Casa 18-A',
      licenseStatus: 'SUSPENDED',
      monthsDue: 2,
      debtAmount: 3700.00,
      lastPaymentDate: '2026-08-12',
      suspensionReason: 'Cuotas vencidas: Septiembre y Octubre 2026.'
    },
    // 5. Residente 3 (Cumbres) - Por vencer
    {
      id: 'usr_003',
      email: 'david.ruiz@heylex.mx',
      password: 'password123',
      name: 'Dr. David Ruiz Calderón',
      gender: 'M',
      avatarVariant: 2,
      phone: '+52 993 555 1122',
      role: 'RESIDENTE',
      avatar: MALE_AVATARS[1],
      communityId: 'com_001',
      zone: 'Av. Las Palmas',
      unit: 'Lote 07',
      licenseStatus: 'ACTIVE',
      monthsDue: 0,
      debtAmount: 0.00,
      lastPaymentDate: '2026-10-01',
      suspensionReason: null
    },
    // 6. Residente 4 (Cumbres) - Moroso 3 meses
    {
      id: 'usr_004',
      email: 'valeria.ortiz@heylex.mx',
      password: 'password123',
      name: 'Sra. Valeria Ortiz Blanco',
      gender: 'F',
      avatarVariant: 2,
      phone: '+52 993 666 3344',
      role: 'RESIDENTE',
      avatar: FEMALE_AVATARS[1],
      communityId: 'com_001',
      zone: 'Privada Magnolia',
      unit: 'Casa 03-C',
      licenseStatus: 'SUSPENDED',
      monthsDue: 3,
      debtAmount: 5550.00,
      lastPaymentDate: '2026-07-28',
      suspensionReason: 'Tres cuotas de mantenimiento acumuladas.'
    },
    // 7. Residente Torre Altavista - Moroso
    {
      id: 'usr_005',
      email: 'torre.moroso@heylex.mx',
      password: 'password123',
      name: 'Lic. Guillermo Padrón',
      gender: 'M',
      avatarVariant: 3,
      phone: '+52 993 777 8899',
      role: 'RESIDENTE',
      avatar: MALE_AVATARS[2],
      communityId: 'com_002',
      zone: 'Torre B',
      unit: 'Depto 802',
      licenseStatus: 'SUSPENDED',
      monthsDue: 1,
      debtAmount: 2400.00,
      lastPaymentDate: '2026-09-04',
      suspensionReason: 'Mantenimiento de elevador y amenidades pendiente.'
    },
    // 8. Residente Torre Altavista - Al Corriente
    {
      id: 'usr_006',
      email: 'torre.activo@heylex.mx',
      password: 'password123',
      name: 'Dra. Carmen Villalobos',
      gender: 'F',
      avatarVariant: 3,
      phone: '+52 993 888 9900',
      role: 'RESIDENTE',
      avatar: FEMALE_AVATARS[2],
      communityId: 'com_002',
      zone: 'Torre A',
      unit: 'Depto PH-01',
      licenseStatus: 'ACTIVE',
      monthsDue: 0,
      debtAmount: 0.00,
      lastPaymentDate: '2026-10-02',
      suspensionReason: null
    },
    // 9. Oficial de Guardia de Seguridad (Caseta de Control de Acceso)
    {
      id: 'usr_guard_01',
      email: 'guardia@heylex.mx',
      password: 'guardia123',
      name: 'Oficial Roberto Gómez',
      gender: 'M',
      avatarVariant: 1,
      phone: '+52 993 555 0101',
      role: 'GUARDIA',
      avatar: MALE_AVATARS[0],
      communityId: 'com_001',
      zone: 'Caseta Principal',
      unit: 'Acceso Vehicular A',
      licenseStatus: 'ACTIVE'
    }
  ];

  function getStoredCommunities() {
    try {
      const data = localStorage.getItem(STORAGE_KEY_COMMUNITIES);
      if (data) {
        const parsed = JSON.parse(data);
        if (Array.isArray(parsed) && parsed.length >= SEED_COMMUNITIES.length) {
          return parsed;
        }
      }
    } catch (e) {}
    localStorage.setItem(STORAGE_KEY_COMMUNITIES, JSON.stringify(SEED_COMMUNITIES));
    return SEED_COMMUNITIES;
  }

  function getStoredResidents() {
    try {
      const data = localStorage.getItem(STORAGE_KEY_RESIDENTS);
      if (data) {
        const parsed = JSON.parse(data);
        if (Array.isArray(parsed)) {
          // Asegurar que las cuentas semilla siempre existan y normalizar sexo + avatar genérico
          const merged = parsed.map((u) => normalizeUserRecord(u));
          SEED_USERS.forEach((seed) => {
            const exists = merged.find((u) => u.email.toLowerCase() === seed.email.toLowerCase());
            if (!exists) {
              merged.push(normalizeUserRecord(seed));
            }
          });
          localStorage.setItem(STORAGE_KEY_RESIDENTS, JSON.stringify(merged));
          return merged;
        }
      }
    } catch (e) {}
    const normalizedSeed = SEED_USERS.map((u) => normalizeUserRecord(u));
    localStorage.setItem(STORAGE_KEY_RESIDENTS, JSON.stringify(normalizedSeed));
    return normalizedSeed;
  }

  function saveStoredResidents(residents) {
    localStorage.setItem(STORAGE_KEY_RESIDENTS, JSON.stringify(residents));
  }

  const ID_MAP = {
    'usr_001': 1665,
    'usr_002': 1666,
    'usr_003': 1667,
    'usr_004': 1668
  };

  function getStoredSession() {
    try {
      const data = localStorage.getItem(STORAGE_KEY_AUTH);
      if (!data) return null;
      const session = JSON.parse(data);
      // Sesión vencida: se descarta (el backend también rechazaría el token)
      if (session && session.expiresAt && Date.now() > Number(session.expiresAt)) {
        localStorage.removeItem(STORAGE_KEY_AUTH);
        return null;
      }
      if (session && session.user) {
        session.user = normalizeUserRecord(session.user);
        if (session.user.id && ID_MAP[session.user.id]) {
          session.user.id = ID_MAP[session.user.id];
        }
      }
      return session;
    } catch (e) {
      return null;
    }
  }

  function saveStoredSession(session) {
    if (!session) {
      localStorage.removeItem(STORAGE_KEY_AUTH);
    } else {
      localStorage.setItem(STORAGE_KEY_AUTH, JSON.stringify(session));
    }
  }

  function getStoredInvites() {
    try {
      const data = localStorage.getItem(STORAGE_KEY_INVITES);
      if (data) return JSON.parse(data);
    } catch (e) {}
    const initial = [
      {
        id: 'inv_' + Math.random().toString(36).substr(2, 9),
        visitorName: 'Ing. Fernando Valenzuela',
        vehiclePlate: 'WTL-894-A',
        entryType: 'VEHICULAR',
        accessType: 'SINGLE_USE',
        validFrom: new Date(Date.now() - 3600000).toISOString(),
        validTo: new Date(Date.now() + 86400000).toISOString(),
        status: 'ACTIVE',
        qrCode: 'HLX-VISIT-894A-' + Date.now(),
        createdAt: new Date().toISOString()
      }
    ];
    localStorage.setItem(STORAGE_KEY_INVITES, JSON.stringify(initial));
    return initial;
  }

  function saveStoredInvites(invites) {
    localStorage.setItem(STORAGE_KEY_INVITES, JSON.stringify(invites));
  }

  const delay = (ms = 350) => new Promise((resolve) => setTimeout(resolve, ms));

  /** ¿El token fue emitido por el backend (JWT real) y no es de demostración? */
  function isRealToken(token) {
    return typeof token === 'string' && !token.startsWith('mock_') && token.split('.').length === 3;
  }

  let sessionExpiredHandled = false;

  /**
   * fetch autenticado contra el backend: agrega `Authorization: Bearer <JWT>`.
   * Si el servidor responde 401 con un token real, la sesión se invalida y se vuelve al login.
   */
  async function apiFetch(url, options = {}) {
    const session = getStoredSession();
    const headers = { ...(options.headers || {}) };
    const sentToken = Boolean(session && isRealToken(session.token));
    if (sentToken) {
      headers['Authorization'] = 'Bearer ' + session.token;
    }

    const resp = await fetch(url, { ...options, headers });

    if (resp.status === 401 && session && !sessionExpiredHandled) {
      sessionExpiredHandled = true;
      saveStoredSession(null);
      window.dispatchEvent(new CustomEvent('heylex:session-expired'));
      const goToLogin = () => window.location.reload();
      if (window.HeylexUI && typeof window.HeylexUI.alert === 'function') {
        window.HeylexUI.alert({
          title: 'Sesión expirada',
          message: 'Tu sesión ha expirado o no es válida. Inicia sesión nuevamente.',
          type: 'error'
        }).then(goToLogin);
      } else {
        goToLogin();
      }
    }
    return resp;
  }

  /**
   * Los datos de demostración (localStorage) solo se usan si USE_MOCK === true.
   * Con USE_MOCK = false los errores del backend se propagan en lugar de ocultarse.
   */
  function assertMockAllowed(context, cause) {
    if (!USE_MOCK) {
      const err = new Error(`No se pudo completar "${context}" con el servidor. Intenta de nuevo más tarde.`);
      err.cause = cause;
      throw err;
    }
  }

  function resolveServiceId(communityId) {
    if (communityId === 'com_001' || communityId === 2 || communityId === '2') return 2;
    if (communityId === 'com_002' || communityId === 1 || communityId === '1') return 1;
    const n = Number(communityId);
    return Number.isInteger(n) && n > 0 ? n : 2;
  }

  return {
    detectGender,
    getAvatarForUser,

    // 1. Iniciar Sesión (POST backend/api.php?action=login)
    async login(email, password) {
      try {
        const res = await fetch('backend/api.php?action=login', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ email: email.trim(), password })
        });
        if (res.ok) {
          const data = await res.json();
          if (data && data.ok && data.user) {
            const session = {
              token: data.token,
              refreshToken: null,
              // Vigencia definida por el servidor (HEYLEX_JWT_TTL, 30 días por defecto)
              expiresAt: Date.now() + (Number(data.expiresIn) > 0 ? Number(data.expiresIn) * 1000 : 30 * 24 * 60 * 60 * 1000),
              user: data.user
            };
            saveStoredSession(session);
            return session;
          } else if (data && data.error) {
            const apiErr = new Error(data.error);
            apiErr.code = 'SERVER_ERROR';
            throw apiErr;
          }
        } else if (res.status === 401) {
          const err = await res.json().catch(() => ({}));
          const authErr = new Error(err.error || 'Credenciales inválidas. Verifica tu correo y contraseña.');
          authErr.code = 'INVALID_CREDENTIALS';
          throw authErr;
        } else {
          const err = await res.json().catch(() => ({}));
          const detail = err.details && (err.details.detail || err.details.location)
            ? ` (${[err.details.location, err.details.detail].filter(Boolean).join(' — ')})`
            : '';
          const srvErr = new Error((err.error || `Error del servidor (${res.status}) al iniciar sesión.`) + detail);
          srvErr.code = 'SERVER_ERROR';
          throw srvErr;
        }
      } catch (e) {
        if (e.code === 'INVALID_CREDENTIALS' || e.code === 'SERVER_ERROR' || (e.message && e.message.includes('Credenciales'))) {
          throw e;
        }
        console.warn('Login con backend MySQL falló, evaluando fallback local:', e);
        assertMockAllowed('inicio de sesión', e);
      }

      assertMockAllowed('inicio de sesión');
      await delay(300);
      const residents = getStoredResidents();
      const user = residents.find(
        (u) => u.email.toLowerCase() === email.trim().toLowerCase() && u.password === password
      );

      if (!user) {
        throw new Error('Credenciales inválidas. Verifica tu correo y contraseña.');
      }

      // Populate community details for residents
      const communities = getStoredCommunities();
      let populatedUser = { ...user };
      if (user.role === 'RESIDENTE') {
        const com = communities.find((c) => c.id === user.communityId) || communities[0];
        populatedUser.community = {
          id: com.id,
          name: com.name,
          address: com.address,
          zone: user.zone,
          unit: user.unit
        };
        populatedUser.membership = {
          status: user.licenseStatus,
          licensePlan: 'Plan Premium Residencial 2026',
          validUntil: '2026-12-31',
          canGenerateOwnQr: user.licenseStatus === 'ACTIVE',
          canInviteVisitors: user.licenseStatus === 'ACTIVE',
          suspensionReason: user.suspensionReason
        };
      }

      const session = {
        token: 'mock_jwt_token_' + btoa(user.email) + '_' + Date.now(),
        refreshToken: 'mock_refresh_' + Math.random().toString(36).substr(2),
        expiresAt: Date.now() + (30 * 24 * 60 * 60 * 1000), // Sesión de demostración (30 días)
        user: populatedUser
      };
      saveStoredSession(session);
      return session;
    },

    // 1b. Canjear Código de Enrolamiento y Crear Cuenta (POST backend/api.php?action=redeem_code)
    async redeemEnrollmentCode(payload) {
      const resp = await fetch('backend/api.php?action=redeem_code', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok || !data.user || !data.token) {
        throw new Error(data.error || 'No se pudo canjear el código de invitación.');
      }
      const session = {
        token: data.token,
        refreshToken: null,
        expiresAt: Date.now() + (Number(data.expiresIn) > 0 ? Number(data.expiresIn) * 1000 : 30 * 24 * 60 * 60 * 1000),
        user: data.user
      };
      saveStoredSession(session);
      return session;
    },

    // 2. Cerrar sesión
    async logout() {
      await delay(150);
      saveStoredSession(null);
      return { success: true };
    },

    getCurrentSession() {
      return getStoredSession();
    },

    async refreshSession() {
      const session = getStoredSession();
      if (!session || !session.token) return null;
      const resp = await apiFetch('backend/api.php?action=my_profile');
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) return session;
      if (data.profile) {
        session.user.name = data.profile.name || session.user.name;
        session.user.phone = data.profile.phone ?? session.user.phone;
      }
      if (data.membership) {
        session.user.membership = data.membership;
      }
      if (data.communityLicense !== undefined) {
        session.user.communityLicense = data.communityLicense;
      }
      localStorage.setItem(STORAGE_KEY_AUTH, JSON.stringify(session));
      return session;
    },

    // 3. Perfil de Residente (GET /api/v1/user/profile)
    async getProfile() {
      const session = getStoredSession();
      if (!session) throw new Error('No hay sesión activa.');

      // Refresh latest license status from residents DB
      const residents = getStoredResidents();
      const freshUser = residents.find((r) => r.id === session.user.id);
      if (freshUser && session.user.role === 'RESIDENTE') {
        session.user.membership.status = freshUser.licenseStatus;
        session.user.membership.canGenerateOwnQr = freshUser.licenseStatus === 'ACTIVE';
        session.user.membership.canInviteVisitors = freshUser.licenseStatus === 'ACTIVE';
        session.user.membership.suspensionReason = freshUser.suspensionReason;
        saveStoredSession(session);
      }

      return { success: true, user: session.user };
    },

    // 4. Toggle demo status
    toggleMockLicense() {
      const session = getStoredSession();
      if (!session || !session.user) return null;
      const cur = session.user.membership.status;
      const newStatus = cur === 'ACTIVE' ? 'SUSPENDED' : 'ACTIVE';
      session.user.membership.status = newStatus;
      session.user.membership.canGenerateOwnQr = newStatus === 'ACTIVE';
      session.user.membership.canInviteVisitors = newStatus === 'ACTIVE';
      session.user.membership.suspensionReason = newStatus === 'ACTIVE' ? null : 'Demostración: Licencia suspendida por cuota administrativa pendiente.';
      saveStoredSession(session);

      // Also persist in residents table
      const residents = getStoredResidents();
      const r = residents.find((x) => x.id === session.user.id);
      if (r) {
        r.licenseStatus = newStatus;
        r.suspensionReason = session.user.membership.suspensionReason;
        saveStoredResidents(residents);
      }
      return session.user;
    },

    // 5. Generar QR de Residente (validado en MySQL)
    async generateResidentPass() {
      const session = getStoredSession();
      if (!session || !session.token) throw new Error('No has iniciado sesión.');

      const resp = await apiFetch('backend/api.php?action=generate_resident_pass', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({})
      });
      const data = await resp.json().catch(() => ({}));

      if (!resp.ok || !data.ok) {
        const err = new Error(data.error || 'Tu membresía o licencia no cuenta con privilegios activos de acceso.');
        if (resp.status === 403) err.code = 'LICENSE_INACTIVE';
        throw err;
      }

      return {
        success: true,
        qrPayload: data.qrPayload,
        token: data.token,
        validUntil: data.validUntil,
        expiresInSeconds: data.expiresInSeconds || 180,
        communityName: session.user.community?.name,
        residenceUnit: session.user.community?.unit,
        holderName: session.user.name
      };
    },

    buildQrValidationUrl(qrToken) {
      const base = window.location.href.split('?')[0].split('#')[0];
      const dir = base.substring(0, base.lastIndexOf('/') + 1);
      const isPhpBuiltIn = (window.location.hostname === '127.0.0.1' || window.location.hostname === 'localhost') && window.location.port && window.location.port !== '80' && window.location.port !== '443';
      const path = isPhpBuiltIn ? 'caseta.html' : 'validar-qr';
      return `${dir}${path}?token=${encodeURIComponent(qrToken)}`;
    },

    // 6. Invitaciones (conectado a MySQL backend/api.php?action=invitations)
    async getInvitations() {
      const session = getStoredSession();
      if (!session) throw new Error('No hay sesión activa.');
      try {
        const resp = await apiFetch('backend/api.php?action=invitations');
        const data = await resp.json().catch(() => ({}));
        if (resp.ok && data.ok && Array.isArray(data.invitations)) {
          saveStoredInvites(data.invitations);
          return data.invitations;
        }
      } catch (e) {
        if (!USE_MOCK) throw e;
      }
      return getStoredInvites();
    },

    async createInvitation(data) {
      const session = getStoredSession();
      if (!session) throw new Error('No hay sesión activa.');

      try {
        const resp = await apiFetch('backend/api.php?action=invitations', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(data)
        });
        const resData = await resp.json().catch(() => ({}));
        if (!resp.ok || !resData.ok) {
          const err = new Error(resData.error || 'No cuentas con privilegios para invitar visitantes.');
          if (resp.status === 403) err.code = 'LICENSE_INACTIVE';
          throw err;
        }
        const createdInv = resData.invitation || {
          id: resData.id,
          visitorName: data.visitorName,
          vehiclePlate: (data.vehiclePlate || '').toUpperCase().trim(),
          entryType: data.entryType || 'VEHICULAR',
          accessType: data.accessType || 'SINGLE_USE',
          validFrom: data.validFrom || new Date().toISOString(),
          validTo: data.validTo || new Date(Date.now() + 24 * 3600 * 1000).toISOString(),
          notes: data.notes || '',
          status: 'ACTIVE',
          qrCode: resData.qrCode
        };
        const invites = getStoredInvites();
        invites.unshift(createdInv);
        saveStoredInvites(invites);
        return { success: true, invitation: createdInv };
      } catch (e) {
        if (e.code === 'LICENSE_INACTIVE' || !USE_MOCK || (e.message && !e.message.includes('Failed to fetch'))) {
          throw e;
        }
      }

      const residents = getStoredResidents();
      const freshUser = residents.find((r) => r.id === session.user.id);
      const status = freshUser ? freshUser.licenseStatus : (session.user.membership?.status || 'ACTIVE');

      if (status !== 'ACTIVE') {
        const err = new Error('No cuentas con privilegios para invitar visitantes.');
        err.code = 'LICENSE_INACTIVE';
        throw err;
      }

      await delay(350);
      const invites = getStoredInvites();
      const codeId = 'HLX-VISIT-' + Math.random().toString(36).substr(2, 7).toUpperCase();
      const durationMs = data.accessType === 'WEEKEND' ? 48 * 3600 * 1000 : 24 * 3600 * 1000;
      const newInvite = {
        id: 'inv_' + Date.now(),
        visitorName: data.visitorName,
        vehiclePlate: (data.vehiclePlate || '').toUpperCase().trim(),
        entryType: data.entryType || 'VEHICULAR',
        accessType: data.accessType || 'SINGLE_USE',
        validFrom: data.validFrom || new Date().toISOString(),
        validTo: data.validTo || new Date(Date.now() + durationMs).toISOString(),
        notes: data.notes || '',
        status: 'ACTIVE',
        qrCode: codeId,
        createdAt: new Date().toISOString()
      };
      invites.unshift(newInvite);
      saveStoredInvites(invites);
      return { success: true, invitation: newInvite };
    },

    async revokeInvitation(id) {
      if (id !== undefined && id !== null && /^\d+$/.test(String(id))) {
        try {
          const resp = await apiFetch(`backend/api.php?action=invitations&id=${encodeURIComponent(id)}`, {
            method: 'DELETE'
          });
          const data = await resp.json().catch(() => ({}));
          if (!resp.ok || !data.ok) {
            throw new Error(data.error || 'No se pudo cancelar la invitación.');
          }
        } catch (e) {
          if (!USE_MOCK || (e.message && !e.message.includes('Failed to fetch'))) {
            throw e;
          }
        }
      }
      const invites = getStoredInvites().filter((inv) => String(inv.id) !== String(id));
      saveStoredInvites(invites);
      return { success: true };
    },

    /* =========================================================================
     * SERVICIOS DE ADMINISTRACIÓN MULTITENANT & CONTROL DE MOROSIDAD
     * ======================================================================= */

    async getPublicCommunities() {
      try {
        const resp = await fetch('backend/api.php?action=public_communities');
        if (resp.ok) {
          const data = await resp.json();
          if (data.ok && Array.isArray(data.communities)) {
            return data.communities;
          }
        }
      } catch (e) {}
      if (USE_MOCK) {
        return getStoredCommunities().map(c => ({ id: resolveServiceId(c.id), name: c.name }));
      }
      return [];
    },

    // 7. Fraccionamientos asignados al Administrador (GET backend/api.php?action=communities)
    async getAdminCommunities() {
      const session = getStoredSession();
      if (!session || !session.user || !['ADMINISTRADOR', 'ADMINISTRADOR_GENERAL'].includes(session.user.role)) {
        throw new Error('Acceso denegado: Se requieren permisos de Administrador.');
      }

      try {
        const resp = await apiFetch('backend/api.php?action=communities');
        if (resp.ok) {
          const data = await resp.json();
          if (data.ok && Array.isArray(data.communities)) {
            return data.communities;
          }
        }
      } catch (e) {
        // Fallback a modo demo si USE_MOCK está activo
      }

      assertMockAllowed('consulta de comunidades');
      await delay(300);
      const allCommunities = getStoredCommunities();
      const assigned = session.user.assignedCommunities || [];
      return allCommunities.filter((c) => assigned.includes(c.id));
    },

    // 7b. Alta de Fraccionamiento / Comunidad (POST backend/api.php?action=communities)
    async createCommunity(payload) {
      const resp = await apiFetch('backend/api.php?action=communities', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok || !data.community) {
        throw new Error(data.error || 'No se pudo registrar el fraccionamiento.');
      }
      return data.community;
    },

    // 7c. Editar Fraccionamiento y Licencia (PUT backend/api.php?action=communities)
    async updateCommunity(communityId, payload) {
      const idSe = resolveServiceId(communityId);
      const resp = await apiFetch('backend/api.php?action=communities', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...payload, communityId: idSe })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok || !data.community) {
        throw new Error(data.error || 'No se pudo actualizar el fraccionamiento.');
      }
      return data.community;
    },

    // 7d. Eliminar Fraccionamiento - baja lógica (DELETE backend/api.php?action=communities)
    async deleteCommunity(communityId) {
      const idSe = resolveServiceId(communityId);
      const resp = await apiFetch(`backend/api.php?action=communities&id_se=${encodeURIComponent(idSe)}`, {
        method: 'DELETE'
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        throw new Error(data.error || 'No se pudo eliminar el fraccionamiento.');
      }
      return data;
    },

    // 7e. Catálogo Maestro de Planes SaaS (GET/POST/PUT/DELETE backend/api.php?action=plans)
    async getPlans(search = '') {
      const params = new URLSearchParams({ action: 'plans' });
      if (search) params.append('search', search);
      const resp = await apiFetch(`backend/api.php?${params.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        throw new Error(data.error || 'No se pudieron consultar los planes.');
      }
      return Array.isArray(data.plans) ? data.plans : [];
    },

    async createPlan(payload) {
      const resp = await apiFetch('backend/api.php?action=plans', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok || !data.plan) {
        throw new Error(data.error || 'No se pudo registrar el plan.');
      }
      return data.plan;
    },

    async updatePlan(idPlan, payload) {
      const resp = await apiFetch('backend/api.php?action=plans', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...payload, id: idPlan })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok || !data.plan) {
        throw new Error(data.error || 'No se pudo actualizar el plan.');
      }
      return data.plan;
    },

    async deletePlan(idPlan) {
      const resp = await apiFetch(`backend/api.php?action=plans&id=${encodeURIComponent(idPlan)}`, {
        method: 'DELETE'
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        throw new Error(data.error || 'No se pudo eliminar el plan.');
      }
      return data;
    },

    // 7f. Planes y Licencias SaaS (GET/POST/PUT/DELETE backend/api.php?action=licenses)
    async getLicenses(search = '') {
      const params = new URLSearchParams({ action: 'licenses' });
      if (search) params.append('search', search);
      const resp = await apiFetch(`backend/api.php?${params.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        throw new Error(data.error || 'No se pudieron consultar las licencias.');
      }
      return Array.isArray(data.licenses) ? data.licenses : [];
    },

    async createLicense(payload) {
      const resp = await apiFetch('backend/api.php?action=licenses', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok || !data.license) {
        throw new Error(data.error || 'No se pudo registrar la licencia.');
      }
      return data.license;
    },

    async updateLicense(idLic, payload) {
      const resp = await apiFetch('backend/api.php?action=licenses', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...payload, id: idLic })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok || !data.license) {
        throw new Error(data.error || 'No se pudo actualizar la licencia.');
      }
      return data.license;
    },

    async deleteLicense(idLic) {
      const resp = await apiFetch(`backend/api.php?action=licenses&id=${encodeURIComponent(idLic)}`, {
        method: 'DELETE'
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        throw new Error(data.error || 'No se pudo eliminar la licencia.');
      }
      return data;
    },

    async activateLicense(code, communityId) {
      const resp = await apiFetch('backend/api.php?action=activate_license', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ code, communityId: resolveServiceId(communityId) })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok || !data.communityLicense) {
        throw new Error(data.error || 'No se pudo activar la licencia.');
      }
      const session = getStoredSession();
      if (session && session.user) {
        session.user.communityLicense = data.communityLicense;
        saveStoredSession(session);
      }
      return data.communityLicense;
    },

    async verifyQrLink(qrPayload) {
      const resp = await apiFetch(`backend/api.php?action=verify_qr_link&token=${encodeURIComponent(qrPayload)}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        throw new Error(data.error || 'No se pudo validar el código QR.');
      }
      return data;
    },

    // 8. Residentes por Fraccionamiento (GET /api/v1/admin/communities/{id}/residents)
    async getCommunityResidents(communityId, filter = 'ALL', search = '') {
      try {
        const idSe = resolveServiceId(communityId);
        const queryParams = new URLSearchParams({
          action: 'residents',
          id_se: idSe,
          filter: filter || 'ALL',
          search: search || ''
        });
        const resp = await apiFetch(`backend/api.php?${queryParams.toString()}`);
        if (resp.ok) {
          const data = await resp.json();
          if (data.ok && Array.isArray(data.residents) && (data.residents.length > 0 || !USE_MOCK)) {
            // Sincronizar en localStorage como cache local
            const local = getStoredResidents();
            data.residents.forEach(r => {
              const idx = local.findIndex(x => String(x.id) === String(r.id) || x.email === r.email);
              if (idx !== -1) {
                local[idx] = { ...local[idx], ...r };
              } else {
                local.push(r);
              }
            });
            saveStoredResidents(local);
            return data.residents;
          }
        }
      } catch (e) {
        // Fallback transparente a localStorage (solo en modo demo)
      }

      assertMockAllowed('consulta de residentes');
      await delay(150);
      const allResidents = getStoredResidents().filter((u) => u.role === 'RESIDENTE');
      
      let filtered = allResidents.filter((r) => r.communityId === communityId);

      if (filter === 'ACTIVE') {
        filtered = filtered.filter((r) => r.licenseStatus === 'ACTIVE');
      } else if (filter === 'SUSPENDED') {
        filtered = filtered.filter((r) => r.licenseStatus === 'SUSPENDED');
      }

      if (search && search.trim() !== '') {
        const q = search.toLowerCase().trim();
        filtered = filtered.filter(
          (r) =>
            r.name.toLowerCase().includes(q) ||
            r.unit.toLowerCase().includes(q) ||
            r.zone.toLowerCase().includes(q) ||
            r.email.toLowerCase().includes(q)
        );
      }

      return filtered;
    },

    // 8b. Listado de usuarios por comunidad y rol (GET backend/api.php?action=users)
    async getCommunityUsers(communityId, role = 'ALL', search = '') {
      const idSe = resolveServiceId(communityId);
      const queryParams = new URLSearchParams({
        action: 'users',
        id_se: idSe,
        role: role || 'ALL',
        search: search || ''
      });
      const resp = await apiFetch(`backend/api.php?${queryParams.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        throw new Error(data.error || 'No se pudo consultar el padrón de usuarios.');
      }
      return Array.isArray(data.users) ? data.users : [];
    },

    // 8c. Alta de usuario: Administrador, Guardia o Residente (POST backend/api.php?action=users)
    async createUser(payload) {
      const resp = await apiFetch('backend/api.php?action=users', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok || !data.user) {
        throw new Error(data.error || 'No se pudo registrar el usuario.');
      }
      if (data.user.role === 'RESIDENTE') {
        const local = getStoredResidents();
        local.unshift(data.user);
        saveStoredResidents(local);
      }
      return data.user;
    },

    // 8d. Editar usuario (PUT backend/api.php?action=users)
    async updateUser(userId, payload) {
      const resp = await apiFetch('backend/api.php?action=users', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...payload, id: userId })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok || !data.user) {
        throw new Error(data.error || 'No se pudo actualizar el usuario.');
      }
      return data.user;
    },

    // 8e. Eliminar usuario - baja lógica (DELETE backend/api.php?action=users)
    async deleteUser(userId) {
      const resp = await apiFetch(`backend/api.php?action=users&id=${encodeURIComponent(userId)}`, {
        method: 'DELETE'
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        throw new Error(data.error || 'No se pudo eliminar el usuario.');
      }
      return data;
    },

    // 9. Métricas y KPIs Financieros (GET /api/v1/admin/communities/{id}/metrics)
    async getCommunityMetrics(communityId) {
      let residents = [];
      try {
        residents = await this.getCommunityResidents(communityId, 'ALL', '');
      } catch (e) {
        residents = getStoredResidents().filter(
          (u) => u.role === 'RESIDENTE' && u.communityId === communityId
        );
      }
      const community = getStoredCommunities().find((c) => c.id === communityId);

      const totalResidents = residents.length;
      const activeResidents = residents.filter((r) => r.licenseStatus === 'ACTIVE').length;
      const suspendedResidents = residents.filter((r) => r.licenseStatus === 'SUSPENDED').length;
      const totalDebt = residents.reduce((sum, r) => sum + (r.debtAmount || 0), 0);
      const monthlyExpected = totalResidents * (community ? community.monthlyFee : 2000);
      const collectionRate = totalResidents > 0 ? Math.round((activeResidents / totalResidents) * 100) : 100;

      return {
        communityName: community ? community.name : 'Fraccionamiento',
        totalResidents,
        activeResidents,
        suspendedResidents,
        totalDebt,
        monthlyFee: community ? community.monthlyFee : 0,
        monthlyExpected,
        collectionRate
      };
    },

    // 10. Cambiar Estatus de Licencia y Acceso (PATCH /api/v1/admin/residents/{id}/license-status)
    async updateResidentLicenseStatus(residentId, newStatus, reason = '') {
      try {
        await apiFetch('backend/api.php?action=update_resident_status', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            residentId,
            status: newStatus,
            reason
          })
        });
      } catch (e) {
        // Fallback local
      }

      await delay(200);
      const residents = getStoredResidents();
      const resident = residents.find((r) => String(r.id) === String(residentId));

      if (!resident) throw new Error('Residente no encontrado');

      resident.licenseStatus = newStatus;
      if (newStatus === 'ACTIVE') {
        resident.debtAmount = 0.00;
        resident.monthsDue = 0;
        resident.lastPaymentDate = new Date().toISOString().split('T')[0];
        resident.suspensionReason = null;
      } else {
        resident.suspensionReason = reason || 'Acceso suspendido por administración.';
        if (resident.monthsDue === 0) resident.monthsDue = 1;
        if (resident.debtAmount === 0) resident.debtAmount = 2000.00;
      }

      saveStoredResidents(residents);

      // Si el residente tiene sesión activa, actualizarla
      const session = getStoredSession();
      if (session && String(session.user.id) === String(residentId)) {
        session.user.membership.status = newStatus;
        session.user.membership.canGenerateOwnQr = newStatus === 'ACTIVE';
        session.user.membership.canInviteVisitors = newStatus === 'ACTIVE';
        session.user.membership.suspensionReason = resident.suspensionReason;
        saveStoredSession(session);
      }

      return { success: true, resident };
    },

    // 11. Comprobar salud y conexión de la API REST / MySQL
    async checkBackendHealth() {
      try {
        const resp = await apiFetch('backend/api.php?action=status');
        if (!resp.ok) throw new Error('Status endpoint failed');
        const data = await resp.json();
        return {
          available: true,
          dbConnected: Boolean(data.database_connected),
          serverTime: data.server_time
        };
      } catch (e) {
        return {
          available: false,
          dbConnected: false,
          error: e.message
        };
      }
    },

    // 12. Bitácora de Accesos en Caseta (GET /backend/api.php?action=access_logs)
    async getAccessLogs(limit = 100, filter = 'ALL', search = '') {
      let logs = [];
      try {
        const resp = await apiFetch(`backend/api.php?action=access_logs&limit=${limit}`);
        if (resp.ok) {
          const data = await resp.json();
          if (data.ok && Array.isArray(data.logs)) {
            logs = data.logs;
          }
        }
      } catch (e) {
        console.warn('API getAccessLogs fallback a demo local:', e);
      }

      if (!logs || logs.length === 0) {
        await delay(150);
        logs = [
          { id: 55, type: 'usuario', name: 'Santos Jim Gon', unit: 'Casa 42-B', vehiclePlate: 'WSR-4421', direction: 'entrada', result: 'permitido', reason: 'Usuario activo', timestamp: '2026-10-31 15:42:10', guardId: 721 },
          { id: 54, type: 'visita', name: 'Lic. Roberto Garza', unit: 'Lote 18-A', vehiclePlate: 'VHK-9920', direction: 'entrada', result: 'permitido', reason: 'QR activo', timestamp: '2026-10-31 15:20:00', guardId: 721 },
          { id: 53, type: 'visita', name: 'Repartidor DHL Express', unit: 'Casa 10', vehiclePlate: 'TB-1102', direction: 'entrada', result: 'denegado', reason: 'QR expirado', timestamp: '2026-10-31 14:55:18', guardId: 721 },
          { id: 52, type: 'usuario', name: 'Dra. Patricia Silva', unit: 'Casa 42-B', vehiclePlate: 'WSR-4421', direction: 'salida', result: 'permitido', reason: 'Usuario activo', timestamp: '2026-10-31 14:10:05', guardId: 721 },
          { id: 51, type: 'visita', name: 'Ing. Fernando Tapia', unit: 'Casa 05', vehiclePlate: 'WSA-7781', direction: 'entrada', result: 'permitido', reason: 'QR activo', timestamp: '2026-10-31 13:30:45', guardId: 721 },
          { id: 50, type: 'visita', name: 'Servicio Técnico Telmex', unit: 'Casa 14-C', vehiclePlate: 'WSR-9011', direction: 'salida', result: 'permitido', reason: 'Salida de visita', timestamp: '2026-10-31 12:45:00', guardId: 721 },
          { id: 49, type: 'usuario', name: 'Lic. Gerardo Núñez', unit: 'Lote 03', vehiclePlate: 'WSP-2234', direction: 'entrada', result: 'denegado', reason: 'Licencia inactiva', timestamp: '2026-10-31 11:15:22', guardId: 721 }
        ];
      }

      // Filtro inteligente
      if (filter && filter !== 'ALL') {
        const f = filter.toUpperCase();
        if (f === 'PERMITTED') logs = logs.filter(l => l.result === 'permitido');
        else if (f === 'DENIED') logs = logs.filter(l => l.result === 'denegado');
        else if (f === 'ENTRADA') logs = logs.filter(l => l.direction === 'entrada');
        else if (f === 'SALIDA') logs = logs.filter(l => l.direction === 'salida');
      }

      // Buscador
      if (search && search.trim()) {
        const q = search.toLowerCase().trim();
        logs = logs.filter(l => 
          (l.name && l.name.toLowerCase().includes(q)) ||
          (l.unit && l.unit.toLowerCase().includes(q)) ||
          (l.vehiclePlate && l.vehiclePlate.toLowerCase().includes(q)) ||
          (l.reason && l.reason.toLowerCase().includes(q))
        );
      }

      return logs;
    },

    // 13. Visitas Programadas Totales (GET /backend/api.php?action=all_visits)
    async getAllVisits(filter = 'ALL', search = '') {
      let visits = [];
      try {
        const resp = await apiFetch('backend/api.php?action=all_visits');
        if (resp.ok) {
          const data = await resp.json();
          if (data.ok && Array.isArray(data.visits)) {
            visits = data.visits;
          }
        }
      } catch (e) {
        console.warn('API getAllVisits fallback a demo local:', e);
      }

      if (!visits || visits.length === 0) {
        await delay(150);
        const invites = getStoredInvites();
        visits = invites.map((inv, idx) => ({
          id: idx + 1,
          visitorName: inv.visitorName,
          visitorPhone: inv.visitorPhone,
          hostName: inv.hostResidentName || 'Ing. Carlos Mendoza',
          hostUnit: inv.hostUnit || 'Casa 42-B',
          visitType: inv.visitType || 'unica',
          validFrom: inv.validFrom,
          validUntil: inv.validUntil,
          vehiclePlate: inv.vehiclePlate || 'N/A',
          qrCode: inv.id,
          reason: inv.reason,
          status: inv.status
        }));
      }

      // Filtro inteligente
      if (filter && filter !== 'ALL') {
        const f = filter.toUpperCase();
        if (f === 'ACTIVE') visits = visits.filter(v => ['activo', 'VALID', 'ACTIVE'].includes(v.status));
        else if (f === 'USED') visits = visits.filter(v => ['usado', 'USED', 'expirado', 'EXPIRED'].includes(v.status));
        else if (f === 'CANCELLED') visits = visits.filter(v => ['cancelado', 'CANCELLED'].includes(v.status));
      }

      // Buscador
      if (search && search.trim()) {
        const q = search.toLowerCase().trim();
        visits = visits.filter(v =>
          (v.visitorName && v.visitorName.toLowerCase().includes(q)) ||
          (v.hostName && v.hostName.toLowerCase().includes(q)) ||
          (v.hostUnit && v.hostUnit.toLowerCase().includes(q)) ||
          (v.vehiclePlate && v.vehiclePlate.toLowerCase().includes(q)) ||
          (v.reason && v.reason.toLowerCase().includes(q))
        );
      }

      return visits;
    },

    // 14. Códigos de Invitación / Enrolamiento ligados al Fraccionamiento y Cupo del Plan
    async getEnrollmentCodes(communityId = null, filter = 'ALL', search = '') {
      let codes = null;
      let licenseSummary = null;
      const idSe = communityId ? resolveServiceId(communityId) : null;
      const qs = idSe ? `&id_se=${encodeURIComponent(idSe)}` : '';

      try {
        const resp = await apiFetch(`backend/api.php?action=enrollment_codes${qs}`);
        const data = await resp.json().catch(() => ({}));
        if (!resp.ok) {
          throw new Error(data.error || 'No se pudieron consultar los códigos de invitación.');
        }
        if (data.ok && Array.isArray(data.codes)) {
          codes = data.codes.map(c => ({
            id: c.id_inv,
            code: c.invitacion_inv,
            type: c.tipo_inv,
            used: parseInt(c.usosactuales_inv || 0, 10),
            maxUses: parseInt(c.usosmaximos_inv || 10, 10),
            createdAt: c.fechacreacion_inv,
            expiresAt: c.fechavencimiento_inv,
            status: c.estado_inv
          }));
          licenseSummary = data.licenseSummary || null;
        }
      } catch (e) {
        if (!USE_MOCK || (e.message && !e.message.includes('Failed to fetch'))) {
          throw e;
        }
        console.warn('API getEnrollmentCodes fallback a demo local:', e);
      }

      if (codes === null) {
        codes = getStoredEnrollmentCodes();
      }

      // Filtro inteligente
      if (filter && filter !== 'ALL') {
        const f = filter.toUpperCase();
        if (f === 'RESIDENT') codes = codes.filter(c => c.type === 'residente');
        else if (f === 'ADMIN') codes = codes.filter(c => c.type === 'administrador');
        else if (f === 'ACTIVE') codes = codes.filter(c => c.status === 'activo' && c.used < c.maxUses);
      }

      // Buscador
      if (search && search.trim()) {
        const q = search.toLowerCase().trim();
        codes = codes.filter(c =>
          (c.code && c.code.toLowerCase().includes(q)) ||
          (c.type && c.type.toLowerCase().includes(q))
        );
      }

      return { codes, licenseSummary };
    },

    async createEnrollmentCode(payload = {}) {
      const reqBody = {
        ...payload,
        communityId: payload.communityId ? resolveServiceId(payload.communityId) : undefined
      };
      const resp = await apiFetch('backend/api.php?action=enrollment_codes', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(reqBody)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) {
        throw new Error(data.error || 'No se pudo generar el código de invitación.');
      }

      return {
        ok: true,
        id: data.id,
        code: data.code,
        expiresAt: data.expiresAt,
        licenseSummary: data.licenseSummary || null,
        message: data.message || 'Código de invitación generado.'
      };
    },

    // 19. Módulo Contable: Consultar Cuotas de Mantenimiento y Adeudos
    async getCuotas(filters = {}) {
      try {
        const queryParams = new URLSearchParams();
        if (filters.communityId) queryParams.append('id_se', resolveServiceId(filters.communityId));
        if (filters.residentId) {
          const mappedId = ID_MAP[filters.residentId] || filters.residentId;
          queryParams.append('id_u', mappedId);
        }
        if (filters.status && filters.status !== 'todas') queryParams.append('status', filters.status);

        const resp = await apiFetch(`backend/api.php?action=cuotas&${queryParams.toString()}`);
        if (resp.ok) {
          const data = await resp.json();
          if (data.ok && Array.isArray(data.cuotas)) {
            let resCuotas = data.cuotas;
            if (filters.residentId) {
              const targetId = String(ID_MAP[filters.residentId] || filters.residentId);
              resCuotas = resCuotas.filter(c => String(c.residentId) === targetId);
            }
            return resCuotas;
          }
        }
      } catch (e) {
        // Fallback a localStorage
      }

      await delay(120);
      let cuotas = getStoredCuotas();

      if (filters.communityId) {
        cuotas = cuotas.filter(c => c.communityId === filters.communityId);
      }
      if (filters.residentId) {
        const targetId = String(filters.residentId);
        cuotas = cuotas.filter(c => String(c.residentId) === targetId || (targetId === '1665' && c.residentId === 'usr_001'));
      }
      if (filters.status && filters.status !== 'todas') {
        cuotas = cuotas.filter(c => c.status === filters.status);
      }
      if (filters.search) {
        const q = filters.search.toLowerCase().trim();
        cuotas = cuotas.filter(c => 
          (c.residentName && c.residentName.toLowerCase().includes(q)) ||
          (c.unit && c.unit.toLowerCase().includes(q)) ||
          (c.concept && c.concept.toLowerCase().includes(q))
        );
      }

      return cuotas;
    },

    // 20. Módulo Contable: Consultar Historial de Pagos y Comprobantes
    async getPagos(filters = {}) {
      try {
        const queryParams = new URLSearchParams();
        if (filters.communityId) queryParams.append('id_se', resolveServiceId(filters.communityId));
        if (filters.residentId) {
          const mappedId = ID_MAP[filters.residentId] || filters.residentId;
          queryParams.append('id_u', mappedId);
        }

        const resp = await apiFetch(`backend/api.php?action=pagos&${queryParams.toString()}`);
        if (resp.ok) {
          const data = await resp.json();
          if (data.ok && Array.isArray(data.pagos)) {
            let resPagos = data.pagos;
            if (filters.residentId) {
              const targetId = String(ID_MAP[filters.residentId] || filters.residentId);
              resPagos = resPagos.filter(p => String(p.residentId) === targetId);
            }
            return resPagos;
          }
        }
      } catch (e) {
        // Fallback a localStorage
      }

      await delay(120);
      let pagos = getStoredPagos();

      if (filters.residentId) {
        const targetId = String(filters.residentId);
        pagos = pagos.filter(p => String(p.residentId) === targetId || (targetId === '1665' && p.residentId === 'usr_001'));
      }
      if (filters.search) {
        const q = filters.search.toLowerCase().trim();
        pagos = pagos.filter(p => 
          (p.folio && p.folio.toLowerCase().includes(q)) ||
          (p.residentName && p.residentName.toLowerCase().includes(q)) ||
          (p.reference && p.reference.toLowerCase().includes(q)) ||
          (p.unit && p.unit.toLowerCase().includes(q))
        );
      }

      return pagos;
    },

    // 21. Módulo Contable: Registrar Pago de Cuota y Reactivación Automática
    async registerPayment(paymentData) {
      const { cuotaId, residentId, amount, method, reference, notes, adminName } = paymentData;

      let backendResult = null;
      try {
        const resp = await apiFetch('backend/api.php?action=register_payment', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            cuotaId,
            amount,
            method,
            reference,
            notes
          })
        });
        if (resp.ok) {
          const data = await resp.json();
          if (data.ok) backendResult = data;
        }
      } catch (e) {
        // Continuar con persistencia local
      }

      await delay(250);
      const cuotas = getStoredCuotas();
      const cuotaIndex = cuotas.findIndex(c => String(c.id) === String(cuotaId));

      if (cuotaIndex === -1 && !backendResult) {
        throw new Error('La cuota a liquidar no fue encontrada en el sistema.');
      }

      const targetCuota = cuotaIndex !== -1 ? cuotas[cuotaIndex] : {
        id: cuotaId,
        residentId: (backendResult && backendResult.residentId) || 'usr_001',
        residentName: (backendResult && backendResult.residentName) || 'Residente HEYLEX',
        unit: 'Lote Residencial',
        concept: 'Cuota Condominal',
        type: 'ordinaria',
        amount: parseFloat(amount || 1850.00),
        status: 'pagada'
      };

      if (cuotaIndex !== -1) {
        targetCuota.status = 'pagada';
        saveStoredCuotas(cuotas);
      }

      // Generar registro contable del pago
      const folio = (backendResult && backendResult.folio)
        ? backendResult.folio
        : 'REC-' + new Date().getFullYear() + '-' + Math.floor(10000 + Math.random() * 90000);

      const now = new Date();
      const newPayment = {
        id: (backendResult && backendResult.paymentId) ? backendResult.paymentId : Date.now(),
        cuotaId: targetCuota.id,
        folio: folio,
        residentId: targetCuota.residentId,
        residentName: targetCuota.residentName,
        unit: targetCuota.unit,
        concept: targetCuota.concept,
        type: targetCuota.type,
        amount: parseFloat(amount || targetCuota.amount),
        paymentMethod: method || 'transferencia',
        reference: reference || ('SPEI-' + Math.random().toString(36).substring(2, 8).toUpperCase()),
        receiptUrl: `recibos/${folio.toLowerCase()}.pdf`,
        paidAt: now.toISOString().replace('T', ' ').substring(0, 19),
        status: 'verificado',
        adminName: adminName || 'Administración HEYLEX',
        notes: notes || 'Liquidación de cuota registrada con éxito.'
      };

      const pagos = getStoredPagos();
      pagos.unshift(newPayment);
      saveStoredPagos(pagos);

      // Evaluar si el residente ya liquidó todos sus adeudos vencidos
      const residents = getStoredResidents();
      const resident = residents.find(r => r.id === targetCuota.residentId);
      let accessReactivated = (backendResult && typeof backendResult.accessReactivated === 'boolean')
        ? backendResult.accessReactivated
        : false;

      if (resident) {
        // Calcular cuotas vencidas restantes
        const remainingOverdue = cuotas.filter(c => c.residentId === targetCuota.residentId && c.status === 'vencida');
        const remainingDebt = remainingOverdue.reduce((sum, c) => sum + (c.amount || 0), 0);

        resident.debtAmount = remainingDebt;
        resident.monthsDue = remainingOverdue.length;
        resident.lastPaymentDate = now.toISOString().split('T')[0];

        // Si ya no tiene adeudos pendientes o vencidos (o el backend ya lo reactivó), reactivar localmente
        if (accessReactivated || remainingOverdue.length === 0) {
          resident.licenseStatus = 'ACTIVE';
          resident.suspensionReason = null;
          accessReactivated = true;

          // Si el usuario actual es este residente, reactivar sesión en vivo
          const session = getStoredSession();
          if (session && session.user && session.user.id === resident.id) {
            session.user.membership.status = 'ACTIVE';
            session.user.membership.canGenerateOwnQr = true;
            session.user.membership.canInviteVisitors = true;
            session.user.membership.suspensionReason = null;
            saveStoredSession(session);
          }
        }

        saveStoredResidents(residents);
      }

      return {
        ok: true,
        payment: newPayment,
        accessReactivated,
        message: accessReactivated 
          ? `¡Pago registrado exitosamente! El residente ha saldado sus adeudos y su acceso QR fue REACTIVADO automáticamente.`
          : `¡Pago registrado con éxito con Folio ${folio}!`
      };
    },

    // 22. Módulo Contable: Resumen de Métricas Financieras (KPIs de Cobranza)
    async getFinanceSummary(communityId = 'com_001') {
      try {
        const resp = await apiFetch(`backend/api.php?action=finance_metrics&id_se=${resolveServiceId(communityId)}`);
        if (resp.ok) {
          const data = await resp.json();
          if (data.ok) return data;
        }
      } catch (e) {
        // Fallback local
      }

      const cuotas = getStoredCuotas().filter(c => !communityId || c.communityId === communityId);
      const pagos = getStoredPagos();

      const totalCollectedMonth = pagos.reduce((sum, p) => sum + (p.amount || 0), 0);
      const overdueCuotas = cuotas.filter(c => c.status === 'vencida');
      const overdueDebt = overdueCuotas.reduce((sum, c) => sum + (c.amount || 0), 0);
      const pendingCuotas = cuotas.filter(c => c.status === 'pendiente');
      const pendingAmount = pendingCuotas.reduce((sum, c) => sum + (c.amount || 0), 0);

      const totalExpected = totalCollectedMonth + overdueDebt + pendingAmount;
      const collectionRate = totalExpected > 0 ? Math.round((totalCollectedMonth / totalExpected) * 100) : 100;

      return {
        totalCollectedMonth,
        overdueDebt,
        overdueCount: overdueCuotas.length,
        pendingAmount,
        pendingCount: pendingCuotas.length,
        collectionRate
      };
    },

    // 23. Módulo Contable: Generar Nueva Cuota
    async generateCuota(cuotaData) {
      const cuotas = getStoredCuotas();
      const newCuota = {
        id: Date.now(),
        communityId: cuotaData.communityId || 'com_001',
        residentId: cuotaData.residentId,
        residentName: cuotaData.residentName || 'Residente',
        unit: cuotaData.unit || 'Lote Condominal',
        concept: cuotaData.concept || 'Cuota de Mantenimiento',
        type: cuotaData.type || 'ordinaria',
        amount: parseFloat(cuotaData.amount || 1850),
        dueDate: cuotaData.dueDate || new Date(Date.now() + 10 * 86400000).toISOString().split('T')[0],
        status: 'pendiente',
        createdAt: new Date().toISOString().replace('T', ' ').substring(0, 19)
      };

      cuotas.unshift(newCuota);
      saveStoredCuotas(cuotas);

      return {
        ok: true,
        cuota: newCuota,
        message: 'Cuota generada y enviada a cuenta del residente.'
      };
    },

    // 24. Datos Bancarios Dinámicos SPEI de la Comunidad
    async getCommunityBankInfo(communityId = 2) {
      try {
        const id_se = resolveServiceId(communityId);
        const resp = await apiFetch(`backend/api.php?action=community_bank_info&id_se=${id_se}`);
        const data = await resp.json();
        if (data && data.ok) {
          return data;
        }
      } catch (err) {
        console.warn('Fallo al obtener datos bancarios de la API:', err);
      }
      return {
        bank: 'BBVA México',
        beneficiary: 'Fraccionamiento Cumbres A.C.',
        clabe: '012 790 00123456789 4',
        whatsapp: '529933784115'
      };
    },

    /* =========================================================================
     * MÓDULO OPERATIVO DE CASETA DE VIGILANCIA & CONTROL DE ACCESO
     * ======================================================================= */

    // 25. Verificación de Pase / QR en Caseta
    async verifyPass(qrPayload, communityId = 'com_001') {
      const payload = String(qrPayload || '').trim();
      const id_se = resolveServiceId(communityId);

      try {
        const resp = await apiFetch('backend/api.php?action=verify_pass', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ qrPayload: payload, id_se })
        });
        if (resp.ok) {
          const data = await resp.json();
          if (data && data.ok) return data;
        }
      } catch (err) {
        console.warn('verifyPass backend API fallback a demo local:', err);
      }

      // --- Fallback Local Mock ---
      await delay(200);

      // A) QR de Residente (HLX-RES|id|...)
      if (payload.startsWith('HLX-RES|') || payload.startsWith('HLX-RES-')) {
        const parts = payload.split('|');
        const residentId = parts[1] || '';
        const residents = getStoredResidents();
        
        let resident = null;
        if (payload.includes('DEMO_MOROSO') || residentId === 'usr_002') {
          resident = residents.find(r => r.id === 'usr_002' || r.licenseStatus === 'SUSPENDED') || {
            id: 'usr_002',
            name: 'Lic. Ana Sofía Garza',
            unit: 'Casa 18-A',
            zone: 'Privada Los Robles',
            phone: '+52 993 987 6543',
            avatar: FEMALE_AVATARS[0],
            licenseStatus: 'SUSPENDED',
            monthsDue: 2,
            debtAmount: 3700.00,
            suspensionReason: 'Cuotas vencidas: Septiembre y Octubre 2026.'
          };
        } else {
          resident = residents.find(r => r.id === residentId) || residents.find(r => r.id === 'usr_001') || residents[0];
        }

        const cuotas = getStoredCuotas();
        const overdue = cuotas.filter(c => c.residentId === resident.id && c.status === 'vencida');
        const overdueCount = overdue.length > 0 ? overdue.length : (resident.monthsDue || 0);
        const debtAmount = overdue.reduce((sum, c) => sum + (c.amount || 0), 0) || (resident.debtAmount || 0);
        const isSuspended = resident.licenseStatus === 'SUSPENDED' || overdueCount > 0;

        if (isSuspended) {
          return {
            ok: true,
            type: 'RESIDENTE',
            permitted: false,
            residentId: resident.id,
            name: resident.name,
            unit: resident.unit,
            zone: resident.zone,
            phone: resident.phone,
            photo: resident.avatar,
            reason: overdueCount > 0
              ? `Acceso Suspendido: Cuenta con ${overdueCount} cuota(s) vencida(s) [$${debtAmount.toLocaleString()} MXN].`
              : (resident.suspensionReason || 'Acceso Suspendido por Administración.'),
            debtAmount,
            overdueCount
          };
        }

        return {
          ok: true,
          type: 'RESIDENTE',
          permitted: true,
          residentId: resident.id,
          name: resident.name,
          unit: resident.unit,
          zone: resident.zone,
          phone: resident.phone,
          photo: resident.avatar,
          reason: 'Residente Al Corriente. Acceso Autorizado.',
          debtAmount: 0,
          overdueCount: 0
        };
      }

      // B) Pase de Visitante (HLX-VISIT-... o token)
      const invites = getStoredInvites();
      const cleanToken = payload.replace('HLX-VISIT-', '').trim();
      let visit = invites.find(inv => 
        inv.qrCode === payload || 
        inv.id === cleanToken || 
        inv.qrCode === cleanToken ||
        payload.includes(String(inv.id))
      );

      // Soporte para pases de demostración rápida en caseta
      if (!visit && (payload.includes('INV-WQGX1M') || cleanToken === 'INV-WQGX1M' || (payload.includes('VISIT') && !payload.includes('EXPIRADO')))) {
        visit = {
          id: 'INV-WQGX1M',
          visitorName: 'Lic. Fernando Tapia Valenzuela',
          vehiclePlate: 'WSA-7781',
          entryType: 'VEHICULAR',
          hostResidentName: 'Ing. Carlos Mendoza R.',
          hostUnit: 'Casa 42-B',
          hostZone: 'Privada Los Robles',
          validUntil: new Date(Date.now() + 8 * 3600000).toISOString(),
          status: 'ACTIVE',
          reason: 'Visita autorizada para reunión condominal'
        };
      }

      if (visit) {
        // Verificar anfitrión
        const residents = getStoredResidents();
        const host = residents.find(r => r.name === visit.hostResidentName || r.unit === visit.hostUnit) || residents[2];
        const isHostSuspended = host && host.licenseStatus === 'SUSPENDED';

        if (isHostSuspended) {
          return {
            ok: true,
            type: 'VISITANTE',
            permitted: false,
            visitorName: visit.visitorName,
            vehiclePlate: visit.vehiclePlate || 'N/A',
            hostName: visit.hostResidentName || host.name,
            hostUnit: visit.hostUnit || host.unit,
            reason: `Acceso Denegado: El residente anfitrión (${host.name}, ${host.unit}) se encuentra en suspensión de derechos.`
          };
        }

        const now = new Date();
        const validTo = visit.validUntil ? new Date(visit.validUntil) : null;
        if (validTo && now > validTo) {
          return {
            ok: true,
            type: 'VISITANTE',
            permitted: false,
            visitorName: visit.visitorName,
            vehiclePlate: visit.vehiclePlate || 'N/A',
            hostName: visit.hostResidentName,
            hostUnit: visit.hostUnit,
            reason: `Pase Expirado: Venció el ${validTo.toLocaleDateString()} ${validTo.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}.`
          };
        }

        if (visit.status === 'USED' || visit.status === 'usada') {
          return {
            ok: true,
            type: 'VISITANTE',
            permitted: false,
            visitorName: visit.visitorName,
            vehiclePlate: visit.vehiclePlate || 'N/A',
            hostName: visit.hostResidentName,
            hostUnit: visit.hostUnit,
            reason: 'Pase de un solo uso ya utilizado con anterioridad.'
          };
        }

        return {
          ok: true,
          type: 'VISITANTE',
          permitted: true,
          visitId: visit.id,
          visitorName: visit.visitorName,
          vehiclePlate: visit.vehiclePlate || 'N/A',
          entryType: visit.entryType || 'VEHICULAR',
          hostName: visit.hostResidentName || 'Ing. Carlos Mendoza',
          hostUnit: visit.hostUnit || 'Casa 42-B',
          hostZone: visit.hostZone || 'Privada Los Robles',
          validTo: visit.validUntil,
          notes: visit.reason || 'Visita autorizada',
          reason: 'Pase de Visitante Válido. Acceso Autorizado.'
        };
      }

      // C) Simulación heurística si se escanea un código de prueba
      if (payload.toUpperCase().includes('MOROSO') || payload.toUpperCase().includes('DEUDA')) {
        return {
          ok: true,
          type: 'RESIDENTE',
          permitted: false,
          name: 'Lic. Ana Sofía Garza',
          unit: 'Casa 18-A',
          zone: 'Privada Los Robles',
          phone: '+52 993 987 6543',
          reason: 'Acceso Suspendido: Cuenta con 2 cuotas vencidas [$3,700 MXN].',
          debtAmount: 3700,
          overdueCount: 2
        };
      }

      if (payload.toUpperCase().includes('PASADO') || payload.toUpperCase().includes('EXPIRADO')) {
        return {
          ok: true,
          type: 'VISITANTE',
          permitted: false,
          visitorName: 'Repartidor DHL Express',
          vehiclePlate: 'TB-1102',
          hostName: 'Sra. Valeria Ortiz Blanco',
          hostUnit: 'Casa 03-C',
          reason: 'Pase Expirado: Vigencia concluida hace 2 horas.'
        };
      }

      return {
        ok: true,
        type: 'DESCONOCIDO',
        permitted: false,
        reason: 'Código QR no reconocido o sin registro en esta caseta.',
        payload
      };
    },

    // 26. Registrar Evento de Cruce en Bitácora Forense
    async recordAccess(data) {
      const session = getStoredSession();
      try {
        const resp = await apiFetch('backend/api.php?action=record_access', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(data)
        });
        if (resp.ok) {
          const res = await resp.json();
          if (res && res.ok) return res;
        }
      } catch (err) {
        console.warn('recordAccess backend API fallback a demo local:', err);
      }

      // Mock Local
      const logs = getStoredAccessLogs();
      const newLog = {
        id: Date.now(),
        type: data.type === 'VISITANTE' ? 'visita' : 'usuario',
        name: data.name || data.visitorName || 'Usuario',
        unit: data.unit || data.hostUnit || 'General',
        vehiclePlate: data.vehiclePlate || 'N/A',
        direction: (data.direction || 'entrada').toLowerCase(),
        result: data.result === 'PERMITTED' ? 'permitido' : 'denegado',
        reason: data.reason || 'Cruce registrado en caseta',
        timestamp: new Date().toISOString().replace('T', ' ').substring(0, 19),
        guardId: session?.user?.id || 'usr_guard_01'
      };
      logs.unshift(newLog);
      saveStoredAccessLogs(logs);

      // Si fue una visita de uso único y fue permitida, marcarla usada
      if (data.visitId) {
        const invites = getStoredInvites();
        const v = invites.find(i => i.id === data.visitId || i.qrCode === data.visitId);
        if (v && data.result === 'PERMITTED') {
          v.status = 'USED';
          saveStoredInvites(invites);
        }
      }

      return {
        ok: true,
        accessId: newLog.id,
        message: 'Cruce registrado en bitácora local.'
      };
    },

    // 27. Registrar Paquetería / Proveedor Exprés
    async registerDelivery(deliveryData) {
      const session = getStoredSession();
      try {
        const resp = await apiFetch('backend/api.php?action=register_delivery', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(deliveryData)
        });
        if (resp.ok) {
          const res = await resp.json();
          if (res && res.ok) return res;
        }
      } catch (err) {
        console.warn('registerDelivery backend API fallback a demo local:', err);
      }

      // Mock Local
      const logs = getStoredAccessLogs();
      const newLog = {
        id: Date.now(),
        type: 'visita',
        name: `${deliveryData.company || 'Paquetería'}: ${deliveryData.visitorName || 'Repartidor'}`,
        unit: deliveryData.unit || 'Lote Condominal',
        vehiclePlate: (deliveryData.vehiclePlate || 'N/A').toUpperCase(),
        direction: 'entrada',
        result: 'permitido',
        reason: `Entrega exprés: ${deliveryData.company || 'Servicio'} - ${deliveryData.notes || 'Paquete recibido'}`,
        timestamp: new Date().toISOString().replace('T', ' ').substring(0, 19),
        guardId: session?.user?.id || 'usr_guard_01'
      };
      logs.unshift(newLog);
      saveStoredAccessLogs(logs);

      return {
        ok: true,
        accessId: newLog.id,
        message: 'Ingreso de paquetería registrado exitosamente.'
      };
    },

    // 28. Consultar Visitas del Día para Búsqueda Rápida en Caseta
    async getGuardVisits(search = '', communityId = 'com_001') {
      const id_se = resolveServiceId(communityId);
      try {
        const resp = await apiFetch(`backend/api.php?action=guard_visits&id_se=${id_se}&search=${encodeURIComponent(search)}`);
        if (resp.ok) {
          const data = await resp.json();
          if (data && data.ok && Array.isArray(data.visits)) {
            return data.visits;
          }
        }
      } catch (err) {
        console.warn('getGuardVisits backend API fallback a demo local:', err);
      }

      // Mock Local
      const invites = getStoredInvites();
      let visits = invites.map((inv, idx) => ({
        id_vp: inv.id || idx + 1,
        nombre_vp: inv.visitorName,
        placas_vp: inv.vehiclePlate || 'N/A',
        tipocruce_vp: inv.entryType || 'vehicular',
        estatus_vp: (inv.status || 'activa').toLowerCase(),
        motivo_vp: inv.reason || 'Visita autorizada',
        fechainicio_vp: inv.validFrom,
        fechafin_vp: inv.validUntil,
        residente_nombre: inv.hostResidentName || 'Ing. Carlos Mendoza',
        residente_unidad: inv.hostUnit || 'Casa 42-B',
        residente_privada: inv.hostZone || 'Privada Los Robles'
      }));

      if (search && search.trim()) {
        const q = search.toLowerCase().trim();
        visits = visits.filter(v => 
          (v.nombre_vp && v.nombre_vp.toLowerCase().includes(q)) ||
          (v.placas_vp && v.placas_vp.toLowerCase().includes(q)) ||
          (v.residente_nombre && v.residente_nombre.toLowerCase().includes(q)) ||
          (v.residente_unidad && v.residente_unidad.toLowerCase().includes(q))
        );
      }

      return visits;
    },

    // 29. Mi Perfil y Cambio de Contraseña (todos los roles autenticados)
    async getMyProfile() {
      const resp = await apiFetch('backend/api.php?action=my_profile');
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo cargar tu perfil.');
      return data.profile;
    },

    async updateMyProfile(payload) {
      const resp = await apiFetch('backend/api.php?action=my_profile', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo actualizar tu perfil.');
      const session = getStoredSession();
      if (session && session.user && data.profile) {
        session.user.name = data.profile.name || session.user.name;
        session.user.phone = data.profile.phone || session.user.phone;
        saveStoredSession(session);
      }
      return data.profile;
    },

    async changePassword(currentPassword, newPassword) {
      const resp = await apiFetch('backend/api.php?action=change_password', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ currentPassword, newPassword })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo cambiar la contraseña.');
      if (data.token) {
        const session = getStoredSession();
        if (session) {
          session.token = data.token;
          saveStoredSession(session);
        }
      }
      return data;
    },

    async requestPasswordReset(email) {
      const resp = await fetch('backend/api.php?action=request_password_reset', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo solicitar el código de recuperación.');
      return data;
    },

    async resetPassword(email, code, newPassword) {
      const resp = await fetch('backend/api.php?action=reset_password', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email, code, newPassword })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo restablecer la contraseña.');
      return data;
    },

    // 30. Edición y Cancelación de Cuotas + Revocación de Códigos + Cancelar Visita
    async updateCuota(id, payload) {
      const resp = await apiFetch(`backend/api.php?action=cuotas&id=${encodeURIComponent(id)}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, ...payload })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo actualizar la cuota.');
      return data.cuota;
    },

    async cancelCuota(id) {
      const resp = await apiFetch(`backend/api.php?action=cuotas&id=${encodeURIComponent(id)}`, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo cancelar la cuota.');
      return data;
    },

    async revokeEnrollmentCode(id) {
      const resp = await apiFetch(`backend/api.php?action=enrollment_codes&id=${encodeURIComponent(id)}`, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo revocar el código.');
      return data;
    },

    async cancelVisit(id, communityId) {
      const idSe = resolveServiceId(communityId);
      const resp = await apiFetch(`backend/api.php?action=invitations&id=${encodeURIComponent(id)}&id_se=${idSe}`, {
        method: 'DELETE'
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo cancelar la visita.');
      return data;
    },

    // 31. Comunicados y Amenidades (CRUD)
    async getComunicados(communityId, includeAll = false) {
      const idSe = resolveServiceId(communityId);
      const qs = includeAll ? '&includeAll=1' : '';
      const resp = await apiFetch(`backend/api.php?action=comunicados&id_se=${idSe}${qs}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudieron cargar los comunicados.');
      return data.comunicados || [];
    },

    async createComunicado(payload) {
      const idSe = resolveServiceId(payload.communityId);
      const resp = await apiFetch(`backend/api.php?action=comunicados&id_se=${idSe}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...payload, communityId: idSe })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo crear el comunicado.');
      return data.comunicado;
    },

    async updateComunicado(id, payload) {
      const resp = await apiFetch(`backend/api.php?action=comunicados&id=${encodeURIComponent(id)}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, ...payload })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo actualizar el comunicado.');
      return data.comunicado;
    },

    async deleteComunicado(id) {
      const resp = await apiFetch(`backend/api.php?action=comunicados&id=${encodeURIComponent(id)}`, {
        method: 'DELETE'
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo eliminar el comunicado.');
      return data;
    },

    async getAmenidades(communityId) {
      const idSe = resolveServiceId(communityId);
      const resp = await apiFetch(`backend/api.php?action=amenidades&id_se=${idSe}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudieron cargar las amenidades.');
      return data.amenidades || [];
    },

    async createAmenidad(payload) {
      const idSe = resolveServiceId(payload.communityId);
      const resp = await apiFetch(`backend/api.php?action=amenidades&id_se=${idSe}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...payload, communityId: idSe })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo crear la amenidad.');
      return data.amenidad;
    },

    async updateAmenidad(id, payload) {
      const resp = await apiFetch(`backend/api.php?action=amenidades&id=${encodeURIComponent(id)}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, ...payload })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo actualizar la amenidad.');
      return data.amenidad;
    },

    async deleteAmenidad(id) {
      const resp = await apiFetch(`backend/api.php?action=amenidades&id=${encodeURIComponent(id)}`, {
        method: 'DELETE'
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo eliminar la amenidad.');
      return data;
    },

    // 32. Cotizaciones B2B / Leads (Landing -> Admin General)
    async createLead(payload) {
      const resp = await fetch('backend/api.php?action=leads', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo registrar la cotización.');
      return data;
    },

    async getLeads(status = '', search = '') {
      const qs = new URLSearchParams({ action: 'leads', status: status || '', search: search || '' });
      const resp = await apiFetch(`backend/api.php?${qs.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudieron cargar las cotizaciones.');
      return data.leads || [];
    },

    async updateLead(id, payload) {
      const resp = await apiFetch(`backend/api.php?action=leads&id=${encodeURIComponent(id)}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, ...payload })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo actualizar la cotización.');
      return data.lead;
    },

    // ==================== PASARELA DE PAGOS (STRIPE / SANDBOX) ====================
    async getPublicPlans() {
      const resp = await apiFetch('backend/api.php?action=public_plans');
      const data = await resp.json().catch(() => []);
      if (!resp.ok) throw new Error(data.error || 'No se pudieron cargar los planes disponibles.');
      return Array.isArray(data) ? data : [];
    },

    async createPaymentIntent(payload) {
      const resp = await apiFetch('backend/api.php?action=create_payment_intent', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || data.ok === false) throw new Error(data.error || 'No se pudo iniciar el pago en línea.');
      return data;
    },

    async createCheckoutSession(payload) {
      const resp = await apiFetch('backend/api.php?action=create_checkout', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || data.ok === false) throw new Error(data.error || 'No se pudo iniciar la sesión de pago.');
      return data;
    },

    async getCheckoutStatus(sessionId) {
      const resp = await apiFetch(`backend/api.php?action=checkout_status&session_id=${encodeURIComponent(sessionId)}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || data.ok === false) throw new Error(data.error || 'No se pudo consultar el estado del pago.');
      return data;
    },

    async sandboxConfirmCheckout(sessionId) {
      const resp = await apiFetch('backend/api.php?action=sandbox_confirm_checkout', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ sessionId })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || data.ok === false) throw new Error(data.error || 'No se pudo confirmar el pago sandbox.');
      return data;
    },

    // ==================== AUDITORÍA ADMINISTRATIVA Y COMPROBANTES SPEI ====================
    async getAuditLogs(communityId = null, module = 'all', search = '') {
      const params = new URLSearchParams({ action: 'audit_logs', module: module || 'all', search: search || '' });
      if (communityId) {
        const idSe = resolveServiceId(communityId);
        if (idSe) params.set('id_se', String(idSe));
      }
      const resp = await apiFetch(`backend/api.php?${params.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo cargar la bitácora de auditoría.');
      return data.logs || [];
    },

    async uploadPaymentProof({ cuotaId, reference = '', notes = '', file }) {
      const fd = new FormData();
      fd.append('cuotaId', String(cuotaId));
      fd.append('reference', reference || '');
      fd.append('notes', notes || '');
      if (file) fd.append('proof', file);
      const resp = await apiFetch('backend/api.php?action=upload_payment_proof', {
        method: 'POST',
        body: fd
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo enviar el comprobante SPEI.');
      return data;
    },

    async reviewPaymentProof(paymentId, decision, notes = '') {
      const resp = await apiFetch('backend/api.php?action=review_payment_proof', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ paymentId, decision, notes })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo procesar la revisión del comprobante.');
      return data;
    },

    async fetchPaymentProofBlobUrl(paymentId) {
      const resp = await apiFetch(`backend/api.php?action=payment_proof_file&id=${encodeURIComponent(paymentId)}`);
      if (!resp.ok) {
        const err = await resp.json().catch(() => ({}));
        throw new Error(err.error || 'No se pudo cargar el archivo del comprobante.');
      }
      const mime = resp.headers.get('Content-Type') || 'application/octet-stream';
      const blob = await resp.blob();
      return { url: URL.createObjectURL(blob), mime };
    },

    // ==================== PAQUETE B: RESERVACIONES, VEHÍCULOS E INCIDENCIAS/SOS ====================
    async getReservations(communityId = null, { amenidadId = null, date = '', status = '' } = {}) {
      const qs = new URLSearchParams({ action: 'reservations' });
      if (communityId) { const idSe = resolveServiceId(communityId); if (idSe) qs.set('id_se', String(idSe)); }
      if (amenidadId) qs.set('amenidadId', String(amenidadId));
      if (date) qs.set('date', date);
      if (status) qs.set('status', status);
      const resp = await apiFetch(`backend/api.php?${qs.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudieron cargar las reservaciones.');
      return data.reservations || [];
    },

    async getReservationSlots(amenidadId, date, communityId = null) {
      const qs = new URLSearchParams({ action: 'reservations', slots: '1', amenidadId: String(amenidadId), date });
      if (communityId) { const idSe = resolveServiceId(communityId); if (idSe) qs.set('id_se', String(idSe)); }
      const resp = await apiFetch(`backend/api.php?${qs.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo consultar disponibilidad.');
      return data.slots || [];
    },

    async createReservation(payload) {
      const resp = await apiFetch('backend/api.php?action=reservations', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo registrar la reservación.');
      return data;
    },

    async updateReservationStatus(id, status = 'cancelada') {
      const resp = await apiFetch(`backend/api.php?action=reservations&id=${encodeURIComponent(id)}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, status })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo actualizar la reservación.');
      return data.reservation;
    },

    async getVehicles(communityId = null, search = '') {
      const qs = new URLSearchParams({ action: 'vehicles', search: search || '' });
      if (communityId) { const idSe = resolveServiceId(communityId); if (idSe) qs.set('id_se', String(idSe)); }
      const resp = await apiFetch(`backend/api.php?${qs.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudieron cargar los vehículos.');
      return data.vehicles || [];
    },

    async createVehicle(payload) {
      const body = { ...payload };
      if (body.communityId) body.communityId = resolveServiceId(body.communityId);
      const resp = await apiFetch('backend/api.php?action=vehicles', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo registrar el vehículo.');
      return data.vehicle;
    },

    async deleteVehicle(id) {
      const resp = await apiFetch(`backend/api.php?action=vehicles&id=${encodeURIComponent(id)}`, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo eliminar el vehículo.');
      return data;
    },

    async getIncidents(communityId = null, { status = '', type = '', onlyActiveEmergencies = false } = {}) {
      const qs = new URLSearchParams({ action: 'incidents' });
      if (communityId) { const idSe = resolveServiceId(communityId); if (idSe) qs.set('id_se', String(idSe)); }
      if (status) qs.set('status', status);
      if (type) qs.set('type', type);
      if (onlyActiveEmergencies) qs.set('onlyActiveEmergencies', '1');
      const resp = await apiFetch(`backend/api.php?${qs.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudieron cargar las incidencias.');
      return data.incidents || [];
    },

    async createIncident(payload) {
      const body = { ...payload };
      if (body.communityId) body.communityId = resolveServiceId(body.communityId);
      const resp = await apiFetch('backend/api.php?action=incidents', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo enviar el reporte.');
      return data;
    },

    async updateIncident(id, payload) {
      const resp = await apiFetch(`backend/api.php?action=incidents&id=${encodeURIComponent(id)}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, ...payload })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo actualizar la incidencia.');
      return data.incident;
    },

    async getFinanceHistory(communityId = null, months = 6) {
      const qs = new URLSearchParams({ action: 'finance_history', months: String(months || 6) });
      if (communityId) { const idSe = resolveServiceId(communityId); if (idSe) qs.set('id_se', String(idSe)); }
      const resp = await apiFetch(`backend/api.php?${qs.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo cargar la gráfica financiera.');
      return data;
    },

    async getMonthlyCuotaConfig(communityId = null) {
      const qs = new URLSearchParams({ action: 'generate_monthly_cuotas' });
      if (communityId) { const idSe = resolveServiceId(communityId); if (idSe) qs.set('id_se', String(idSe)); }
      const resp = await apiFetch(`backend/api.php?${qs.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo cargar la configuración mensual.');
      return data;
    },

    async generateMonthlyCuotas(payload) {
      const body = { ...payload };
      if (body.communityId) body.communityId = resolveServiceId(body.communityId);
      const resp = await apiFetch('backend/api.php?action=generate_monthly_cuotas', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudieron emitir las mensualidades.');
      return data;
    },

    async getNotifications(communityId = null, limit = 30) {
      const qs = new URLSearchParams({ action: 'notifications', limit: String(limit || 30) });
      if (communityId) { const idSe = resolveServiceId(communityId); if (idSe) qs.set('id_se', String(idSe)); }
      const resp = await apiFetch(`backend/api.php?${qs.toString()}`);
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudieron cargar las notificaciones.');
      return data;
    },

    async markNotificationsRead({ id = null, markAllRead = false } = {}) {
      const resp = await apiFetch('backend/api.php?action=notifications', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(markAllRead ? { markAllRead: true } : { id })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo actualizar notificaciones.');
      return data;
    },

    async testSmtp(toEmail = '') {
      const resp = await apiFetch('backend/api.php?action=test_smtp', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ toEmail })
      });
      const data = await resp.json().catch(() => ({}));
      if (!resp.ok || !data.ok) throw new Error(data.error || 'No se pudo probar el servidor SMTP.');
      return data;
    }
  };
})();

window.HeylexAPI = HeylexAPI;
