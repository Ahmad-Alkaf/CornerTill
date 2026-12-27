// Laravel will give you `null` value for nullable fields in the database;
// So, optional fields should never treated as `undefined`.
// ❌ `name?:string`
// ✅ `name:string|null`
// This way we can easily use triple equal `===`/`!==` with null values
// and be confident we don't treat falsy values (e.g., "false", 0, "",...etc) as `null`.

interface CreatedUpdated {
  created_at: string; updated_at: string;
}

interface BasicModel extends CreatedUpdated {
  id: string;
}

interface SoftDelete {
  deleted_at: string | null;
}

export interface ICreateUser {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  role: 'Owner' | 'Maintainer' | 'Cashier';
}

export interface IUser extends ICreateUser, BasicModel, SoftDelete {
  email_verified_at: string;
  business_id: string;
  /** False: the account signed up with Google, and nobody knows its password. */
  has_password?: boolean;
}

export type PageProps<T extends Record<string, unknown> = Record<string, unknown>,> = T & {
  flash: {
    success: string | null;
    error: string | null;
    warning: string | null;
    message: string | null;
  };
  auth: { user: IUser | null; business: IBusiness | null };
  /** Launch switches from config/features.php (shared by HandleInertiaRequests). */
  features: IFeatures;
}

export type AuthPageProps<
  T extends Record<string, unknown> = Record<string, unknown>,
> = PageProps<T> & {
  override auth: { user: IUser; business: IBusiness };
};

export interface IProduct extends ICreateProduct, BasicModel {
  business_id: string;
  createdBy_id: string;
  created_by?: IUser;
}

export interface ICreateProduct {
  name: string;
  imageFile: File | null;
  img: string | null;
  /**barcode numbers */
  barcode: string | null;
  price: number | null;
  stock: number | null;
  description: string | null;
}

export interface ICreateBill {
  /** ID of the bill, or of the edit, that a Submit of this cart makes. A second Submit of the
   * same cart sends the same ID, so the server does not save it two times. */
  newId?: string;
  /** This cart at its last Submit (cartKey()). When the cart is still the same, the
   * payment window keeps the payment that was submitted. */
  submittedCart?: string;
  /** The cash that the customer handed over at the sale. Null: paid digitally. */
  cashReceived: number | null;
  /** A new bill: "later" when the customer does not pay all of it now. An edited bill: how the
   * customer pays the difference to the new total. */
  rest?: IPaymentMethod | "later" | null;
  /** An edited bill that costs less than the customer paid: how the shop gives money back. */
  giveBack?: IPaymentMethod;
  /** An edited bill: the correction of a payment at the sale that was entered wrong. */
  salePayment?: ISalePayment;
  /** The name of the customer that the cashier typed in this window. Undefined: not changed here. */
  newName?: string;
  bill_details: ICreateBillDetail[];
}

export interface IBill extends ICreateBill, BasicModel {
  business_id: string;
  business?: IBusiness;
  createdBy_id: string;
  created_by?: IUser;
  override bill_details: IBillDetail[];
  /** Tax rate of the sale (0.15 is 15%). It does not change when the business changes.
   * Null only for a bill that the old code wrote and that is not filled yet (Utilities/saleValues.ts). */
  taxPercent: number | null;
  /** Currency of the sale. Null only if the business had none. */
  currency: string | null;
  /** What the customer had to pay, tax included. Null only for a bill that is not filled yet. */
  total: number | null;
  /** The money for the bill at the sale, without the change. Null: no edit changed the bill, so
   * it comes from `cashReceived` and `total` (Utilities/billPayments.ts). */
  paidAtSale: number | null;
  /** The last edit. Null: never edited. */
  editId: string | null;
  /** The payments after the sale, the oldest first. */
  payments?: IBillPayment[];
  /** The name that the shop wrote when the customer did not pay all of the bill. */
  customerName: string | null;
  /** The list of the bills only: all bills with this name. Null: no name. */
  customer?: {
    /** Null: no unpaid bill. */
    debt: IDebtor | null;
    /** The number of all bills, also the paid ones. */
    bills: number;
  } | null;
}

export type IPaymentMethod = "cash" | "digital";

export interface ISalePayment {
  /** Without the change. */
  amount: number;
  method: IPaymentMethod;
}

export interface IBillPayment {
  id: string;
  /** Below 0: money that the shop gave back after an edit made the bill smaller. */
  amount: number;
  method: IPaymentMethod;
  created_at: string;
}

/** The page data of a receipt: only what the receipt shows, because each person with the
 * link can read it (BillController::receipt()). */
export interface IReceipt {
  id: string;
  created_at: string;
  /** The date of the last edit. */
  changed_at: string | null;
  cashReceived: number | null;
  paidAtSale: number | null;
  taxPercent: number;
  currency: string;
  total: number;
  /** The name of the account that made the bill. */
  cashier: string | null;
  business: Pick<
    IBusiness,
    "name" | "logo" | "address" | "taxIdentificationNumber"
  >;
  bill_details: IReceiptLine[];
  payments: IBillPayment[];
}

export interface IReceiptLine {
  id: string;
  quantity: number;
  price: number | null;
  productName: string;
  img: string | null;
}

/** What all customers still owe, with one amount for each currency. */
export interface IUnpaidBills {
  count: number;
  /** Date of the oldest bill that is not paid. */
  oldest: string | null;
  amounts: ICurrencyAmount[];
}

/** What one customer with a name still owes. */
export interface IDebtor extends IUnpaidBills {
  name: string;
}

export interface ICurrencyAmount {
  /** Null only for a bill that is not filled yet. */
  currency: string | null;
  amount: number;
}

export interface ICreateBillDetail {
  quantity: number;
  product_id: string;
  product: IProduct;
}

export interface IBillDetail extends ICreateBillDetail, BasicModel {
  bill_id: string;
  /** Unit price of the sale, tax not included. It does not change when the product changes. */
  price: number | null;
  /** Product name at the time of the sale. Null only for a row that is not filled yet (Utilities/saleValues.ts). */
  productName: string | null;
}

export interface ICreateBusiness {
  name: string;
  logo: string | null;
  logoFile: File | null;
  country: string;
  /** Null for a business that signed up with the short form and did not add it yet. */
  city: string | null;
  address: string | null;
  currency: string;
  taxPercent: number;
  phone: string | null;
  countryCallingCode: string;
  taxIdentificationNumber: string | null;
}

export interface IBusiness extends ICreateBusiness, BasicModel {
}

export interface ILaravelPaginate<T extends object> {
  current_page: number;
  data: T[];
  first_page_url: string;
  from: number;
  last_page: number;
  last_page_url: string;
  links: {
    active: boolean;
    label: string;
    url: string | null;
  }[];
  next_page_url: string | null;
  path: string;
  per_page: number;
  prev_page_url: string | null;
  to: number;
  total: number;
}

/**if the state of the modal is `create` then no data needed but when updating or showing there will be a data (data is Product, User...etc)
 */
export type IModalAction<T extends object> = {
  open: boolean;
} & (
    | {
      state: "create";
      data: null;
    }
    | {
      state: "edit" | "show";
      data: T;
    }
  );

//shared filter between resources
type IFilter<
  T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
  search: string;
};

type PagePropsWithFilter<T extends IFilter>
  = PageProps & {
    filter: T
  }


export interface IFilterProduct extends IFilter {
  stock: number | 'out';
  orderBy: "name" |
  "name-desc" |
  "created_at" |
  "created_at-desc" |
  "updated_at" |
  "updated_at-desc" |
  "stock-highest" |
  "stock-lowest";
}

export interface IFilterBill extends IFilter {
  /** The search is the name of one customer, and not a part of it. */
  exact: boolean;
  /** "1": only the bills that are not paid. */
  unpaid?: string;
}

export interface IFilterCheckout extends IFilter {
  barcode: string;
}


export interface IDashboard {
  cards: {
    sales: { value: number; increase: number }; //Total amount of bills' total-price (tax included) (last 24 hours)
    bills: { value: number; increase: number }; //number of bills (last 7 days)
    productsCount: number; //number of products (all time).
    cashPaymentPercentage: number; //percentage of the received money that was cash (last 7 days)
    credit: { receivedToday: ({ currency: string } & Record<IPaymentMethod, number>)[]; unpaid: IUnpaidBills } | null; //null: no debt, and no payment after a sale
  };
  charts: {
    billsDailyCount: [number, number, number, number, number, number, number];
    monthlySales: [number, number, number, number, number, number, number, number, number, number, number, number];
    accountsBillsDailyCount: { account: string; bills: number }[];
  },
  productsOutOfStock: ILaravelPaginate<IProduct>;
  /** The store has a product, and a bill (all time). The first-run card shows until both are true. */
  firstRun: { hasProduct: boolean; hasBill: boolean };
}

interface ICustomer extends CreatedUpdated {
  id: number;
  billable_type: string;//"App\Models\Business"
  paddle_id: string;
  name: string;
  email: string;
  trial_ends_at: string;
  billable_id: string;
}

// type CheckoutRes = {
//   items: { priceId: string, quantity: number }[];
//   customer: ICustomer;
//   custom: object[];
//   returnUrl: string;
// }

export type CheckoutOptions = {
  settings: {
    displayMode: string;
    frameStyle: string;
    successUrl: string;
    theme: 'light' | 'dark';
    frameTarget: string;
    frameInitialHeight: string;
  },
  items: { priceId: string, quantity: number }[];
  customer: { id: string; },
}

export type IFeatures = {
  /** false = free beta: no Paddle plans, pricing, or subscription pages. */
  paymentsEnabled: boolean;
  /** Social login providers that show a button and accept a login. */
  social: { google: boolean; github: boolean; x: boolean };
};

/** Resource limits of every business during the free beta. */
export type BetaMaxResources = {
  accounts: number,
  products: number,
  bills: number,
};

export type Plan = 'Advanced' | 'Enhanced' | 'Basic';
export type PlansMaxResources = {
  basic: {
    accounts: number,
    products: number,
    bills: number,
  },
  enhanced: {
    accounts: number,
    products: number,
    bills: number,
  },
  advanced: {
    accounts: number,
    products: number,
    bills: number,
  },
};

export type ISubscriptionLinks = {
  basic: { monthly: CheckoutOptions, annually: CheckoutOptions } | null;
  enhanced: { monthly: CheckoutOptions, annually: CheckoutOptions } | null;
  advanced: { monthly: CheckoutOptions, annually: CheckoutOptions } | null;
  /**
   * Business's progress reached.
   */
  progress: {
    accounts: { reached: number; max: number };
    products: { reached: number; max: number };
    bills: { reached: number; max: number };
  } | null;
  subscribedTo: Plan | 'Trial' | 'Beta' | null;//Trail is not Plan. Beta is the free beta (PAYMENTS_ENABLED=false). null means not subscribed
  onTrial: string | null;//trial ends date if on trial otherwise null
  /**
   * Recurring: Active sub and not trail nor grace period.
   * Canceled: Was active sub but has canceled now.
   * Grace Period: Canceled but still active until expires.
   * Past Due: payment failed, customer should update payment method.
   */
  state: 'Recurring' | 'Canceled' | 'Grace Period' | 'Past Due' | 'Paused' | null;
  lastPayment: {
    amount: number;
    currency: string;
    date: string;
  } | null;
  nextPayment: {
    amount: number;
    currency: string;
    date: string;
  } | null;
  gracePeriodExpiresAt: string | null;//date
} & ({
  subscribedTo: 'Advanced';
  basic: { monthly: CheckoutOptions, annually: CheckoutOptions };
  enhanced: { monthly: CheckoutOptions, annually: CheckoutOptions };
  advanced: null;
} | {
  subscribedTo: 'Enhanced';
  basic: { monthly: CheckoutOptions, annually: CheckoutOptions };
  enhanced: null;
  advanced: { monthly: CheckoutOptions, annually: CheckoutOptions };
} | {
  subscribedTo: 'Basic';
  basic: null;
  enhanced: { monthly: CheckoutOptions, annually: CheckoutOptions };
  advanced: { monthly: CheckoutOptions, annually: CheckoutOptions };
} | {
  subscribedTo: 'Beta';
  basic: null;
  enhanced: null;
  advanced: null;
} | {
  subscribedTo: 'Trial' | null;
  basic: { monthly: CheckoutOptions, annually: CheckoutOptions };
  enhanced: { monthly: CheckoutOptions, annually: CheckoutOptions };
  advanced: { monthly: CheckoutOptions, annually: CheckoutOptions };
})